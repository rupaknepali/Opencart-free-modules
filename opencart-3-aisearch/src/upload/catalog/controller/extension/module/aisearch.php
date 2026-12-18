<?php
class ControllerExtensionModuleAisearch extends Controller {
	public function query() {
		$json = array('filters' => '', 'results' => array());
		if (!(int)$this->config->get('module_aisearch_status')) {
			$this->response->addHeader('Content-Type: application/json');
			$this->response->setOutput(json_encode($json));
			return;
		}
		$q = trim(html_entity_decode((string)($this->request->post['q'] ?? ($this->request->get['q'] ?? '')), ENT_QUOTES, 'UTF-8'));
		if ($q !== '') {
			$this->load->model('extension/module/aisearch');
			$this->load->model('tool/image');
			$limit = max(2, min(24, (int)$this->config->get('module_aisearch_limit') ?: 8));
			$res = $this->model_extension_module_aisearch->semanticSearch($q, $limit, true);
			foreach ($res['results'] as &$r) {
				$r['name'] = html_entity_decode((string)$r['name'], ENT_QUOTES, 'UTF-8');
				$r['href'] = html_entity_decode($this->url->link('product/product', 'product_id=' . $r['product_id'], true), ENT_QUOTES, 'UTF-8');
				$r['thumb'] = $r['image'] ? $this->model_tool_image->resize($r['image'], 160, 160) : $this->model_tool_image->resize('placeholder.png', 160, 160);
				$r['price_text'] = $this->currency->format((float)$r['price'], $this->session->data['currency']);
			}
			$json = $res;
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function injectHeader(&$route, &$args, &$output) {
		if (!(int)$this->config->get('module_aisearch_status') || !(int)$this->config->get('module_aisearch_instant')) return;
		$queryUrl = html_entity_decode($this->url->link('extension/module/aisearch/query', '', true), ENT_QUOTES, 'UTF-8');
		$widget = '<style>#ais-dropdown{position:absolute;z-index:1060;background:#fff;border:1px solid #ddd;border-radius:4px;box-shadow:0 6px 18px rgba(0,0,0,.14);width:100%;max-height:340px;overflow-y:auto;display:none;top:100%;left:0;margin-top:2px;}</style>'
			. '<script type="text/javascript">(function(){'
			. 'if(window._aisInit) return; window._aisInit=true;'
			. 'var inp=document.querySelector("#search input[name=\'search\'], input[name=\'search\']"); if(!inp) return;'
			. 'var wrap=inp.closest("#search")||inp.parentElement; wrap.style.position="relative";'
			. 'var dd=document.createElement("div"); dd.id="ais-dropdown"; wrap.appendChild(dd);'
			. 'var t=null; inp.addEventListener("input", function(){ var q=inp.value.trim(); clearTimeout(t); if(q.length<3){ dd.style.display="none"; return; }'
			. 't=setTimeout(function(){ fetch(' . json_encode($queryUrl) . ',{method:"POST",headers:{"Content-Type":"application/x-www-form-urlencoded"},body:"q="+encodeURIComponent(q)}).then(function(r){return r.json();}).then(function(j){'
			. 'if(!j.results||!j.results.length){ dd.style.display="none"; return; }'
			. 'var h="<div style=\"padding:6px 10px;background:#f5f5f5;border-bottom:1px solid #ddd;font-weight:600;\">AI Semantic Matches"+(j.filters?" ("+j.filters+")":"")+"</div>";'
			. 'j.results.slice(0,5).forEach(function(item){ h+="<a href=\""+item.href+"\" style=\"display:flex;justify-content:space-between;padding:8px 10px;border-bottom:1px solid #eee;color:#222;text-decoration:none;\"><span><strong>"+item.name+"</strong></span><span class=\"label label-primary\">"+item.price_text+"</span></a>"; });'
			. 'dd.innerHTML=h; dd.style.display="block"; }); }, 240); });'
			. 'document.addEventListener("click", function(e){ if(!wrap.contains(e.target)) dd.style.display="none"; });'
			. '})();</script>';
		$output .= $widget;
	}

	public function injectSearchResults(&$route, &$args, &$output) {
		if (!(int)$this->config->get('module_aisearch_status')) return;
		$q = trim(html_entity_decode((string)($this->request->get['search'] ?? ''), ENT_QUOTES, 'UTF-8'));
		if ($q === '') return;
		$this->load->model('extension/module/aisearch');
		$this->load->model('tool/image');
		$limit = max(2, min(24, (int)$this->config->get('module_aisearch_limit') ?: 8));
		$res = $this->model_extension_module_aisearch->semanticSearch($q, $limit, true);
		if (!$res['results']) return;

		$heading = trim((string)$this->config->get('module_aisearch_banner')) ?: 'AI Semantic Results';
		$filterPill = $res['filters'] ? ' <span class="label label-default">' . htmlspecialchars($res['filters'], ENT_QUOTES, 'UTF-8') . '</span>' : '';
		$cards = '<div class="row">';
		foreach ($res['results'] as $r) {
			$cleanName = html_entity_decode((string)$r['name'], ENT_QUOTES, 'UTF-8');
			$href = $this->url->link('product/product', 'product_id=' . $r['product_id'], true);
			$thumb = $r['image'] ? $this->model_tool_image->resize($r['image'], 200, 200) : $this->model_tool_image->resize('placeholder.png', 200, 200);
			$priceTxt = $this->currency->format((float)$r['price'], $this->session->data['currency']);
			$cards .= '<div class="col-sm-3"><div class="thumbnail" style="border:1px solid #337ab7;">'
				. '<a href="' . $href . '"><img src="' . $thumb . '" alt="' . htmlspecialchars($cleanName, ENT_QUOTES, 'UTF-8') . '" style="max-height:140px;"/></a>'
				. '<div class="caption"><h5><a href="' . $href . '">' . htmlspecialchars($cleanName, ENT_QUOTES, 'UTF-8') . '</a></h5>'
				. '<p><strong>' . htmlspecialchars($priceTxt, ENT_QUOTES, 'UTF-8') . '</strong> <span class="label label-success pull-right">Score ' . htmlspecialchars((string)$r['score'], ENT_QUOTES, 'UTF-8') . '</span></p>'
				. '</div></div></div>';
		}
		$cards .= '</div>';

		$panel = '<div id="aisearch-results-panel" class="panel panel-primary" style="margin-top:15px;">'
			. '<div class="panel-heading"><h4 class="panel-title"><i class="fa fa-magic"></i> ' . htmlspecialchars($heading, ENT_QUOTES, 'UTF-8') . $filterPill . '</h4></div>'
			. '<div class="panel-body">' . $cards . '</div></div>';

		$pos = strpos($output, '<h2>');
		if ($pos !== false) $output = substr_replace($output, $panel, $pos, 0);
		else $output = $panel . $output;
	}
}
