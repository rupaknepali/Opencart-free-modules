<?php
namespace Opencart\Catalog\Controller\Extension\Aisearch\Module;
/**
 * Catalog Controller for AISearch: header semantic autocomplete + product/search hybrid results.
 */
class Aisearch extends \Opencart\System\Engine\Controller {
	public function query(): void {
		$json = ['filters' => '', 'results' => []];
		if (!(int)$this->config->get('module_aisearch_status')) {
			$this->response->addHeader('Content-Type: application/json');
			$this->response->setOutput(json_encode($json));
			return;
		}
		$q = trim(html_entity_decode((string)($this->request->post['q'] ?? ($this->request->get['q'] ?? '')), ENT_QUOTES, 'UTF-8'));
		if ($q !== '') {
			$this->load->model('extension/aisearch/module/aisearch');
			$this->load->model('tool/image');
			$limit = max(2, min(24, (int)$this->config->get('module_aisearch_limit') ?: 8));
			$res = $this->model_extension_aisearch_module_aisearch->semanticSearch($q, $limit, true);
			foreach ($res['results'] as &$r) {
				$r['name'] = html_entity_decode((string)$r['name'], ENT_QUOTES, 'UTF-8');
				$r['href'] = str_replace('&amp;', '&', $this->url->link('product/product', 'language=' . $this->config->get('config_language') . '&product_id=' . $r['product_id']));
				$r['thumb'] = $r['image'] ? $this->model_tool_image->resize($r['image'], 160, 160) : $this->model_tool_image->resize('placeholder.png', 160, 160);
				$r['price_text'] = $this->currency->format((float)$r['price'], $this->session->data['currency']);
			}
			$json = $res;
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function injectHeader(string &$route, array &$args, mixed &$output): void {
		if (!(int)$this->config->get('module_aisearch_status') || !(int)$this->config->get('module_aisearch_instant')) {
			return;
		}
		$queryUrl = str_replace('&amp;', '&', $this->url->link('extension/aisearch/module/aisearch.query', 'language=' . $this->config->get('config_language')));
		$widget = '<style>#ais-dropdown{position:absolute;z-index:1060;background:#fff;border:1px solid #dee2e6;border-radius:8px;box-shadow:0 8px 24px rgba(0,0,0,.14);width:100%;max-height:360px;overflow-y:auto;display:none;top:100%;left:0;margin-top:4px;}</style>'
			. '<script type="text/javascript">(function(){'
			. 'if(window._aisInit) return; window._aisInit=true;'
			. 'var inp=document.querySelector("#search input[name=\'search\'], input[name=\'search\']"); if(!inp) return;'
			. 'var wrap=inp.closest("#search")||inp.parentElement; wrap.style.position="relative";'
			. 'var dd=document.createElement("div"); dd.id="ais-dropdown"; wrap.appendChild(dd);'
			. 'var t=null; inp.addEventListener("input", function(){ var q=inp.value.trim(); clearTimeout(t); if(q.length<3){ dd.style.display="none"; return; }'
			. 't=setTimeout(function(){ fetch(' . json_encode($queryUrl) . ',{method:"POST",headers:{"Content-Type":"application/x-www-form-urlencoded"},body:"q="+encodeURIComponent(q)}).then(function(r){return r.json();}).then(function(j){'
			. 'if(!j.results||!j.results.length){ dd.style.display="none"; return; }'
			. 'var h="<div class=\"p-2 border-bottom bg-light small fw-semibold text-primary\">AI Semantic Matches"+(j.filters?" ("+j.filters+")":"")+"</div>";'
			. 'j.results.slice(0,5).forEach(function(item){ h+="<a href=\""+item.href+"\" class=\"d-flex align-items-center justify-content-between p-2 text-decoration-none text-dark border-bottom\"><span><strong>"+item.name+"</strong></span><span class=\"badge bg-primary\">"+item.price_text+"</span></a>"; });'
			. 'dd.innerHTML=h; dd.style.display="block"; }); }, 240); });'
			. 'document.addEventListener("click", function(e){ if(!wrap.contains(e.target)) dd.style.display="none"; });'
			. '})();</script>';
		$output .= $widget;
	}

	public function injectSearchResults(string &$route, array &$args, mixed &$output): void {
		if (!(int)$this->config->get('module_aisearch_status')) {
			return;
		}
		$q = trim(html_entity_decode((string)($this->request->get['search'] ?? ''), ENT_QUOTES, 'UTF-8'));
		if ($q === '') {
			return;
		}
		$this->load->model('extension/aisearch/module/aisearch');
		$this->load->model('tool/image');
		$limit = max(2, min(24, (int)$this->config->get('module_aisearch_limit') ?: 8));
		$res = $this->model_extension_aisearch_module_aisearch->semanticSearch($q, $limit, true);
		if (!$res['results']) {
			return;
		}

		$heading = trim((string)$this->config->get('module_aisearch_banner')) ?: 'AI Semantic Results';
		$filterPill = $res['filters'] ? ' <span class="badge bg-light text-dark ms-2">' . htmlspecialchars($res['filters'], ENT_QUOTES, 'UTF-8') . '</span>' : '';
		$cards = '';
		foreach ($res['results'] as $r) {
			$cleanName = html_entity_decode((string)$r['name'], ENT_QUOTES, 'UTF-8');
			$href = $this->url->link('product/product', 'language=' . $this->config->get('config_language') . '&product_id=' . $r['product_id']);
			$thumb = $r['image'] ? $this->model_tool_image->resize($r['image'], 200, 200) : $this->model_tool_image->resize('placeholder.png', 200, 200);
			$priceTxt = $this->currency->format((float)$r['price'], $this->session->data['currency']);
			$cards .= '<div class="col"><div class="card h-100 border-primary">'
				. '<a href="' . $href . '"><img src="' . $thumb . '" class="card-img-top p-2" style="max-height:150px;object-fit:contain;" alt="' . htmlspecialchars($cleanName, ENT_QUOTES, 'UTF-8') . '"/></a>'
				. '<div class="card-body d-flex flex-column">'
				. '<h6 class="card-title"><a href="' . $href . '" class="text-decoration-none">' . htmlspecialchars($cleanName, ENT_QUOTES, 'UTF-8') . '</a></h6>'
				. '<div class="mt-auto d-flex justify-content-between align-items-center"><strong class="text-dark">' . htmlspecialchars($priceTxt, ENT_QUOTES, 'UTF-8') . '</strong>'
				. '<span class="badge bg-success">Score ' . htmlspecialchars((string)$r['score'], ENT_QUOTES, 'UTF-8') . '</span></div>'
				. '</div></div></div>';
		}

		$panel = '<div id="aisearch-results-panel" class="card border-primary my-3">'
			. '<div class="card-header bg-primary text-white"><i class="fa-solid fa-wand-magic-sparkles me-2"></i><strong>' . htmlspecialchars($heading, ENT_QUOTES, 'UTF-8') . '</strong>' . $filterPill . '</div>'
			. '<div class="card-body"><div class="row row-cols-1 row-cols-sm-2 row-cols-md-4 g-3">' . $cards . '</div></div></div>';

		$marker = '<h2>';
		$pos = strpos($output, $marker);
		if ($pos !== false) {
			$output = substr_replace($output, $panel, $pos, 0);
		} else {
			$output = $panel . $output;
		}
	}
}
