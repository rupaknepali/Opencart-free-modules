<?php
namespace Opencart\System\Library\Extension\Excelport;
/**
 * Zero-dependency .xlsx reader and writer built on ZipArchive, XMLWriter and XMLReader.
 * Supports multiple worksheets, frozen headers, auto-filters, shared strings, rich text,
 * inline strings, sparse column references and Excel serial date conversion.
 */
class Xlsx {
	/**
	 * Write multiple sheets to an .xlsx file.
	 *
	 * Each sheet entry:
	 *   ['name' => 'Products', 'headers' => ['product_id', ...], 'rows' => [[...], ...]]
	 */
	public function write(string $filepath, array $sheets): void {
		if (!class_exists('ZipArchive')) {
			throw new \RuntimeException('PHP ZipArchive extension is required.');
		}

		if (!$sheets) {
			throw new \InvalidArgumentException('At least one worksheet is required.');
		}

		$zip = new \ZipArchive();
		$opened = $zip->open($filepath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);

		if ($opened !== true) {
			throw new \RuntimeException('Unable to create XLSX archive at ' . $filepath);
		}

		$usedNames = [];
		$normalized = [];

		foreach ($sheets as $index => $sheet) {
			$name = $this->sanitizeSheetName((string)($sheet['name'] ?? ('Sheet' . ($index + 1))), $usedNames);
			$usedNames[] = strtolower($name);
			$normalized[] = [
				'name'    => $name,
				'headers' => array_values($sheet['headers'] ?? []),
				'rows'    => $sheet['rows'] ?? []
			];
		}

		$tempFiles = [];

		try {
			$zip->addFromString('[Content_Types].xml', $this->buildContentTypes(count($normalized)));
			$zip->addFromString('_rels/.rels', $this->buildRootRels());
			$zip->addFromString('xl/workbook.xml', $this->buildWorkbook($normalized));
			$zip->addFromString('xl/_rels/workbook.xml.rels', $this->buildWorkbookRels(count($normalized)));
			$zip->addFromString('xl/styles.xml', $this->buildStyles());

			foreach ($normalized as $idx => $sheet) {
				$tmp = tempnam(sys_get_temp_dir(), 'xl_sheet_');

				if ($tmp === false) {
					throw new \RuntimeException('Unable to create temporary worksheet file.');
				}

				$tempFiles[] = $tmp;
				$this->writeWorksheetXml($tmp, $sheet['headers'], $sheet['rows']);
				$zip->addFile($tmp, 'xl/worksheets/sheet' . ($idx + 1) . '.xml');
			}

			if (!$zip->close()) {
				throw new \RuntimeException('Failed to finalize XLSX archive.');
			}
		} finally {
			foreach ($tempFiles as $tmp) {
				if (is_file($tmp)) {
					@unlink($tmp);
				}
			}
		}
	}

	/**
	 * Read all worksheets from an .xlsx file into an associative array keyed by sheet name:
	 *   ['Products' => ['headers' => [...], 'rows' => [ [header => value, ...], ... ]], ...]
	 */
	public function read(string $filepath): array {
		if (!class_exists('ZipArchive')) {
			throw new \RuntimeException('PHP ZipArchive extension is required.');
		}

		if (!is_file($filepath)) {
			throw new \RuntimeException('Uploaded file not found.');
		}

		$zip = new \ZipArchive();

		if ($zip->open($filepath) !== true) {
			throw new \RuntimeException('Invalid or corrupted .xlsx file.');
		}

		try {
			$workbookXml = $zip->getFromName('xl/workbook.xml');

			if ($workbookXml === false) {
				throw new \RuntimeException('Missing xl/workbook.xml inside .xlsx archive.');
			}

			$relsMap = $this->parseWorkbookRels((string)$zip->getFromName('xl/_rels/workbook.xml.rels'));
			$sharedStrings = $this->parseSharedStrings($zip);
			$dateStyles = $this->parseDateStyleIndexes((string)$zip->getFromName('xl/styles.xml'));

			$wbReader = new \XMLReader();
			$wbReader->XML($workbookXml, 'UTF-8', LIBXML_NONET);

			$sheetDefs = [];

			while ($wbReader->read()) {
				if ($wbReader->nodeType === \XMLReader::ELEMENT && $wbReader->localName === 'sheet') {
					$name = (string)$wbReader->getAttribute('name');
					$rId = (string)$wbReader->getAttributeNs('id', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships');

					if (!$rId) {
						$rId = (string)$wbReader->getAttribute('r:id');
					}

					$target = $relsMap[$rId] ?? '';

					if ($target !== '') {
						$target = ltrim($target, '/');

						if (strpos($target, 'xl/') !== 0) {
							$target = 'xl/' . $target;
						}

						$sheetDefs[] = ['name' => $name, 'target' => $target];
					}
				}
			}

			$wbReader->close();

			$result = [];

			foreach ($sheetDefs as $def) {
				$sheetXml = $zip->getFromName($def['target']);

				if ($sheetXml === false) {
					continue;
				}

				$result[$def['name']] = $this->parseWorksheet($sheetXml, $sharedStrings, $dateStyles);
			}

			return $result;
		} finally {
			$zip->close();
		}
	}

	/**
	 * Convert Excel serial date numbers or date strings to YYYY-MM-DD.
	 */
	public static function normalizeDate(string $value): string {
		$value = trim($value);

		if ($value === '' || $value === '0000-00-00') {
			return '0000-00-00';
		}

		if (preg_match('/^(\d{4}-\d{2}-\d{2})(?:[ T].*)?$/', $value, $m)) {
			return $m[1];
		}

		if (is_numeric($value)) {
			$serial = (float)$value;

			// Excel 1900 date system serials between 1970 and 2100.
			if ($serial >= 25569 && $serial <= 73050) {
				return gmdate('Y-m-d', (int)round(($serial - 25569) * 86400));
			}
		}

		$ts = strtotime($value);

		if ($ts !== false) {
			return date('Y-m-d', $ts);
		}

		return $value;
	}

	private function writeWorksheetXml(string $tmpFile, array $headers, array $rows): void {
		$xw = new \XMLWriter();
		$xw->openUri($tmpFile);
		$xw->startDocument('1.0', 'UTF-8', 'yes');

		$xw->startElement('worksheet');
		$xw->writeAttribute('xmlns', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');

		$colCount = count($headers);
		$rowCount = count($rows) + 1;
		$lastCol = $this->colLetter(max(0, $colCount - 1));

		$xw->startElement('dimension');
		$xw->writeAttribute('ref', 'A1:' . $lastCol . $rowCount);
		$xw->endElement();

		// Freeze row 1 so headers stay visible while scrolling.
		$xw->startElement('sheetViews');
		$xw->startElement('sheetView');
		$xw->writeAttribute('workbookViewId', '0');
		$xw->startElement('pane');
		$xw->writeAttribute('ySplit', '1');
		$xw->writeAttribute('topLeftCell', 'A2');
		$xw->writeAttribute('activePane', 'bottomLeft');
		$xw->writeAttribute('state', 'frozen');
		$xw->endElement();
		$xw->endElement();
		$xw->endElement();

		// Estimate comfortable column widths from header and first 50 rows.
		if ($colCount > 0) {
			$widths = [];

			foreach ($headers as $c => $h) {
				$widths[$c] = max(11, min(42, mb_strlen((string)$h, 'UTF-8') + 4));
			}

			$sample = array_slice($rows, 0, 50);

			foreach ($sample as $row) {
				$values = array_values($row);

				foreach ($headers as $c => $unused) {
					$v = isset($values[$c]) ? (string)$values[$c] : '';
					$lineLen = mb_strlen(strtok($v, "\r\n") ?: '', 'UTF-8');
					$widths[$c] = max($widths[$c], min(42, $lineLen + 3));
				}
			}

			$xw->startElement('cols');

			foreach ($widths as $c => $w) {
				$xw->startElement('col');
				$xw->writeAttribute('min', (string)($c + 1));
				$xw->writeAttribute('max', (string)($c + 1));
				$xw->writeAttribute('width', (string)$w);
				$xw->writeAttribute('customWidth', '1');
				$xw->endElement();
			}

			$xw->endElement();
		}

		$xw->startElement('sheetData');

		// Row 1: Styled header row.
		$xw->startElement('row');
		$xw->writeAttribute('r', '1');
		$xw->writeAttribute('ht', '22');
		$xw->writeAttribute('customHeight', '1');

		foreach ($headers as $c => $header) {
			$this->writeCell($xw, $this->colLetter($c) . '1', (string)$header, 1, false);
		}

		$xw->endElement();

		// Data rows.
		$rNum = 2;

		foreach ($rows as $row) {
			$xw->startElement('row');
			$xw->writeAttribute('r', (string)$rNum);

			$values = array_values($row);

			foreach ($headers as $c => $unused) {
				$val = $values[$c] ?? '';
				$isNum = is_int($val) || is_float($val);
				$this->writeCell($xw, $this->colLetter($c) . $rNum, $val, 0, $isNum);
			}

			$xw->endElement();
			$rNum++;
		}

		$xw->endElement(); // sheetData

		if ($colCount > 0) {
			$xw->startElement('autoFilter');
			$xw->writeAttribute('ref', 'A1:' . $lastCol . $rowCount);
			$xw->endElement();
		}

		$xw->endElement(); // worksheet
		$xw->endDocument();
		$xw->flush();
	}

	private function writeCell(\XMLWriter $xw, string $ref, mixed $value, int $style, bool $isNumeric): void {
		$xw->startElement('c');
		$xw->writeAttribute('r', $ref);

		if ($style > 0) {
			$xw->writeAttribute('s', (string)$style);
		}

		if ($isNumeric && is_numeric($value)) {
			$xw->writeAttribute('t', 'n');
			$xw->writeElement('v', (string)$value);
		} else {
			$str = $this->cleanXmlString((string)$value);
			$xw->writeAttribute('t', 'inlineStr');
			$xw->startElement('is');
			$xw->startElement('t');
			$xw->writeAttribute('xml:space', 'preserve');
			$xw->text($str);
			$xw->endElement();
			$xw->endElement();
		}

		$xw->endElement();
	}

	private function parseWorkbookRels(string $xml): array {
		$map = [];

		if ($xml === '') {
			return $map;
		}

		$reader = new \XMLReader();
		$reader->XML($xml, 'UTF-8', LIBXML_NONET);

		while ($reader->read()) {
			if ($reader->nodeType === \XMLReader::ELEMENT && $reader->localName === 'Relationship') {
				$id = (string)$reader->getAttribute('Id');
				$target = (string)$reader->getAttribute('Target');

				if ($id !== '' && $target !== '') {
					$map[$id] = $target;
				}
			}
		}

		$reader->close();

		return $map;
	}

	private function parseSharedStrings(\ZipArchive $zip): array {
		$xml = $zip->getFromName('xl/sharedStrings.xml');

		if ($xml === false) {
			return [];
		}

		$strings = [];
		$reader = new \XMLReader();
		$reader->XML($xml, 'UTF-8', LIBXML_NONET);

		$inSi = false;
		$inT = false;
		$buffer = '';

		while ($reader->read()) {
			if ($reader->nodeType === \XMLReader::ELEMENT) {
				if ($reader->localName === 'si') {
					$inSi = true;
					$buffer = '';
				} elseif ($inSi && $reader->localName === 't') {
					$inT = true;

					if ($reader->isEmptyElement) {
						$inT = false;
					}
				}
			} elseif ($reader->nodeType === \XMLReader::TEXT || $reader->nodeType === \XMLReader::CDATA || $reader->nodeType === \XMLReader::SIGNIFICANT_WHITESPACE) {
				if ($inSi && $inT) {
					$buffer .= $reader->value;
				}
			} elseif ($reader->nodeType === \XMLReader::END_ELEMENT) {
				if ($reader->localName === 't') {
					$inT = false;
				} elseif ($reader->localName === 'si') {
					$strings[] = $buffer;
					$inSi = false;
				}
			}
		}

		$reader->close();

		return $strings;
	}

	private function parseDateStyleIndexes(string $xml): array {
		if ($xml === '') {
			return [];
		}

		$customFormats = [];
		$dateXfs = [];

		$reader = new \XMLReader();
		$reader->XML($xml, 'UTF-8', LIBXML_NONET);

		$inCellXfs = false;
		$xfIndex = 0;

		while ($reader->read()) {
			if ($reader->nodeType === \XMLReader::ELEMENT) {
				if ($reader->localName === 'numFmt') {
					$id = (int)$reader->getAttribute('numFmtId');
					$code = strtolower((string)$reader->getAttribute('formatCode'));
					$customFormats[$id] = $code;
				} elseif ($reader->localName === 'cellXfs') {
					$inCellXfs = true;
					$xfIndex = 0;
				} elseif ($inCellXfs && $reader->localName === 'xf') {
					$fmtId = (int)$reader->getAttribute('numFmtId');
					$isDate = ($fmtId >= 14 && $fmtId <= 22);

					if (!$isDate && isset($customFormats[$fmtId])) {
						$code = preg_replace('/\[[^\]]+\]/', '', $customFormats[$fmtId]);

						if (preg_match('/[ymd]/', $code) && !preg_match('/[#0]\.0/', $code)) {
							$isDate = true;
						}
					}

					if ($isDate) {
						$dateXfs[$xfIndex] = true;
					}

					$xfIndex++;
				}
			} elseif ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->localName === 'cellXfs') {
				$inCellXfs = false;
			}
		}

		$reader->close();

		return $dateXfs;
	}

	private function parseWorksheet(string $xml, array $sharedStrings, array $dateStyles): array {
		$reader = new \XMLReader();
		$reader->XML($xml, 'UTF-8', LIBXML_NONET);

		$headers = [];
		$rows = [];
		$currentRow = [];
		$rowIndex = 0;
		$colIdx = 0;
		$cellType = '';
		$cellStyle = 0;
		$inCell = false;
		$inVal = false;
		$inIs = false;
		$inT = false;
		$cellBuf = '';

		while ($reader->read()) {
			if ($reader->nodeType === \XMLReader::ELEMENT) {
				$name = $reader->localName;

				if ($name === 'row') {
					$currentRow = [];
					$rAttr = $reader->getAttribute('r');
					$rowIndex = $rAttr !== null ? (int)$rAttr : ($rowIndex + 1);
					$colIdx = 0;
				} elseif ($name === 'c') {
					$inCell = true;
					$cellType = (string)$reader->getAttribute('t');
					$cellStyle = (int)$reader->getAttribute('s');
					$ref = (string)$reader->getAttribute('r');

					if ($ref !== '') {
						$colIdx = $this->colIndex($ref);
					}

					$cellBuf = '';

					if ($reader->isEmptyElement) {
						$inCell = false;
						$colIdx++;
					}
				} elseif ($inCell && $name === 'v') {
					$inVal = true;
					$cellBuf = '';
				} elseif ($inCell && $name === 'is') {
					$inIs = true;
					$cellBuf = '';
				} elseif ($inCell && $inIs && $name === 't') {
					$inT = true;

					if ($reader->isEmptyElement) {
						$inT = false;
					}
				}
			} elseif ($reader->nodeType === \XMLReader::TEXT || $reader->nodeType === \XMLReader::CDATA || $reader->nodeType === \XMLReader::SIGNIFICANT_WHITESPACE) {
				if ($inVal || ($inIs && $inT)) {
					$cellBuf .= $reader->value;
				}
			} elseif ($reader->nodeType === \XMLReader::END_ELEMENT) {
				$name = $reader->localName;

				if ($name === 'v') {
					$inVal = false;
				} elseif ($name === 't' && $inIs) {
					$inT = false;
				} elseif ($name === 'is') {
					$inIs = false;
				} elseif ($name === 'c') {
					$val = $cellBuf;

					if ($cellType === 's') {
						$val = $sharedStrings[(int)$cellBuf] ?? '';
					} elseif ($cellType === 'b') {
						$val = $cellBuf === '1' ? '1' : '0';
					} elseif (($cellType === '' || $cellType === 'n') && isset($dateStyles[$cellStyle]) && is_numeric($cellBuf)) {
						$val = self::normalizeDate($cellBuf);
					}

					$currentRow[$colIdx] = $val;
					$inCell = false;
					$colIdx++;
				} elseif ($name === 'row') {
					if ($rowIndex === 1 && !$headers) {
						ksort($currentRow);
						$maxCol = $currentRow ? max(array_keys($currentRow)) : -1;

						for ($i = 0; $i <= $maxCol; $i++) {
							$headers[$i] = strtolower(trim((string)($currentRow[$i] ?? '')));
						}
					} elseif ($headers && $currentRow) {
						$assoc = [];
						$hasValue = false;

						foreach ($headers as $i => $key) {
							if ($key === '') {
								continue;
							}

							$v = (string)($currentRow[$i] ?? '');

							if (trim($v) !== '') {
								$hasValue = true;
							}

							$assoc[$key] = $v;
						}

						if ($hasValue) {
							$rows[] = $assoc;
						}
					}
				}
			}
		}

		$reader->close();

		return [
			'headers' => array_values(array_filter($headers, static fn($h) => $h !== '')),
			'rows'    => $rows
		];
	}

	private function colLetter(int $index): string {
		$letter = '';
		$index++;

		while ($index > 0) {
			$mod = ($index - 1) % 26;
			$letter = chr(65 + $mod) . $letter;
			$index = intdiv($index - 1, 26);
		}

		return $letter;
	}

	private function colIndex(string $ref): int {
		if (!preg_match('/^([A-Z]+)/i', $ref, $m)) {
			return 0;
		}

		$letters = strtoupper($m[1]);
		$idx = 0;

		for ($i = 0, $len = strlen($letters); $i < $len; $i++) {
			$idx = $idx * 26 + (ord($letters[$i]) - 64);
		}

		return $idx - 1;
	}

	private function sanitizeSheetName(string $name, array $usedLower): string {
		$clean = preg_replace('/[\\\\\\/\\?\\*\\[\\]:]+/', ' ', trim($name));
		$clean = trim(mb_substr($clean ?: 'Sheet', 0, 31, 'UTF-8'));

		if ($clean === '') {
			$clean = 'Sheet';
		}

		$candidate = $clean;
		$n = 2;

		while (in_array(strtolower($candidate), $usedLower, true)) {
			$suffix = ' ' . $n;
			$candidate = mb_substr($clean, 0, 31 - strlen($suffix), 'UTF-8') . $suffix;
			$n++;
		}

		return $candidate;
	}

	private function cleanXmlString(string $str): string {
		if (function_exists('mb_convert_encoding')) {
			$str = mb_convert_encoding($str, 'UTF-8', 'UTF-8');
		}

		// Strip XML 1.0 illegal control characters while keeping tab, LF and CR.
		return (string)preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $str);
	}

	private function buildContentTypes(int $sheetCount): string {
		$overrides = '';

		for ($i = 1; $i <= $sheetCount; $i++) {
			$overrides .= '<Override PartName="/xl/worksheets/sheet' . $i . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
		}

		return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
			. '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
			. '<Default Extension="xml" ContentType="application/xml"/>'
			. '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
			. '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
			. $overrides
			. '</Types>';
	}

	private function buildRootRels(): string {
		return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
			. '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
			. '</Relationships>';
	}

	private function buildWorkbook(array $sheets): string {
		$xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
			. '<sheets>';

		foreach ($sheets as $idx => $sheet) {
			$xml .= '<sheet name="' . htmlspecialchars($sheet['name'], ENT_XML1 | ENT_QUOTES, 'UTF-8') . '" sheetId="' . ($idx + 1) . '" r:id="rId' . ($idx + 1) . '"/>';
		}

		$xml .= '</sheets></workbook>';

		return $xml;
	}

	private function buildWorkbookRels(int $sheetCount): string {
		$xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';

		for ($i = 1; $i <= $sheetCount; $i++) {
			$xml .= '<Relationship Id="rId' . $i . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $i . '.xml"/>';
		}

		$xml .= '<Relationship Id="rId' . ($sheetCount + 1) . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';
		$xml .= '</Relationships>';

		return $xml;
	}

	private function buildStyles(): string {
		return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
			. '<fonts count="2">'
			. '<font><sz val="11"/><name val="Calibri"/></font>'
			. '<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
			. '</fonts>'
			. '<fills count="3">'
			. '<fill><patternFill patternType="none"/></fill>'
			. '<fill><patternFill patternType="gray125"/></fill>'
			. '<fill><patternFill patternType="solid"><fgColor rgb="FF1E293B"/></patternFill></fill>'
			. '</fills>'
			. '<borders count="2">'
			. '<border><left/><right/><top/><bottom/><diagonal/></border>'
			. '<border><left/><right/><top/><bottom style="thin"><color rgb="FF0F172A"/></bottom><diagonal/></border>'
			. '</borders>'
			. '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
			. '<cellXfs count="2">'
			. '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
			. '<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"/>'
			. '</cellXfs>'
			. '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
			. '</styleSheet>';
	}
}
