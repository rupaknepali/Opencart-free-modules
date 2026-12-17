<?php
namespace Opencart\Catalog\Controller\Extension\Aisupportservice\Module;
/**
 * Catalog Bridge Controller for Option B: verifies orders locally in OpenCart DB,
 * then queries Python FastAPI + PostgreSQL pgvector service for grounded RAG answers.
 */
class Aisupportservice extends \Opencart\System\Engine\Controller {
	public function footer(string &$route, array &$args, mixed &$output): void {
		if (!(int)$this->config->get('module_aisupportservice_status')) {
			return;
		}
		$title = trim((string)$this->config->get('module_aisupportservice_title')) ?: 'AI Support (pgvector)';
		$disclosure = trim((string)$this->config->get('module_aisupportservice_disclosure')) ?: 'AI Support backed by PostgreSQL pgvector RAG.';
		$allowOrder = (int)$this->config->get('module_aisupportservice_order_lookup');
		$lang = 'language=' . $this->config->get('config_language');
		$askUrl = str_replace('&amp;', '&', $this->url->link('extension/aisupportservice/module/aisupportservice.ask', $lang, true));

		$widget = '
<style id="aisvc-css">
#aisvc-launcher { position:fixed; right:20px; bottom:20px; z-index:9992; border-radius:999px; box-shadow:0 8px 24px rgba(15,23,42,.22); }
#aisvc-drawer { display:none; position:fixed; right:20px; bottom:76px; width:370px; max-width:calc(100vw - 32px); z-index:9993; border-radius:14px; overflow:hidden; box-shadow:0 18px 42px rgba(15,23,42,.28); background:#fff; border:1px solid #d0d7de; }
#aisvc-msgs { height:290px; overflow-y:auto; padding:12px; background:#f8fafc; font-size:13.5px; }
.svc-msg { margin-bottom:10px; padding:9px 11px; border-radius:10px; line-height:1.45; }
.svc-user { background:#0f766e; color:#fff; margin-left:36px; }
.svc-bot { background:#fff; color:#1e293b; border:1px solid #e2e8f0; margin-right:24px; }
.svc-cite { display:inline-block; margin-top:6px; margin-right:6px; font-size:11.5px; padding:2px 7px; border-radius:999px; background:#ecfdf5; color:#047857; text-decoration:none; border:1px solid #a7f3d0; }
</style>
<button type="button" id="aisvc-launcher" class="btn btn-dark px-3 py-2"><i class="fa-solid fa-microchip me-2"></i>' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</button>
<div id="aisvc-drawer">
  <div class="bg-dark text-white px-3 py-2 d-flex justify-content-between align-items-center">
    <div><i class="fa-solid fa-database me-2"></i><strong>' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</strong></div>
    <button type="button" id="aisvc-close" class="btn btn-sm btn-light py-0 px-2">&times;</button>
  </div>
  <div class="px-3 py-1 bg-light border-bottom text-muted" style="font-size:11.5px;"><i class="fa-solid fa-circle-info me-1"></i>' . htmlspecialchars($disclosure, ENT_QUOTES, 'UTF-8') . '</div>
  <div id="aisvc-msgs"><div class="svc-msg svc-bot">Ask anything about store manuals, policies, or verified order status via PostgreSQL pgvector.</div></div>' . ($allowOrder ? '
  <div class="px-2 py-2 bg-white border-top">
    <div class="row g-1">
      <div class="col-4"><input type="number" id="svc-order-id" class="form-control form-control-sm" placeholder="Order #"/></div>
      <div class="col-8"><input type="email" id="svc-order-email" class="form-control form-control-sm" placeholder="Order Email"/></div>
    </div>
  </div>' : '') . '
  <div class="p-2 bg-white border-top">
    <div class="input-group input-group-sm">
      <input type="text" id="svc-input" class="form-control" placeholder="Ask a support question..."/>
      <button type="button" id="svc-send" class="btn btn-dark"><i class="fa-solid fa-paper-plane"></i></button>
    </div>
  </div>
</div>
<script type="text/javascript">(function(){
  var drawer = document.getElementById("aisvc-drawer");
  var msgs = document.getElementById("aisvc-msgs");
  var inp = document.getElementById("svc-input");
  function escHtml(s){ var d=document.createElement("div"); d.textContent=s||""; return d.innerHTML; }
  function addMsg(cls, text, cites){
    var div = document.createElement("div"); div.className = "svc-msg " + cls;
    div.innerHTML = escHtml(text).replace(/\n/g, "<br>");
    if (cites && cites.length){
      var w = document.createElement("div");
      cites.forEach(function(c){
        var a = document.createElement("a"); a.className = "svc-cite";
        a.textContent = "pgvector Source: " + c.title; a.href = c.url || "#"; w.appendChild(a);
      });
      div.appendChild(w);
    }
    msgs.appendChild(div); msgs.scrollTop = msgs.scrollHeight;
  }
  document.getElementById("aisvc-launcher").addEventListener("click", function(){
    drawer.style.display = drawer.style.display === "block" ? "none" : "block";
  });
  document.getElementById("aisvc-close").addEventListener("click", function(){ drawer.style.display = "none"; });
  function sendQ(){
    var q = (inp.value || "").trim(); if (!q) return; inp.value = "";
    addMsg("svc-user", q);
    var oid = (document.getElementById("svc-order-id") || {}).value || "";
    var omail = (document.getElementById("svc-order-email") || {}).value || "";
    fetch(' . json_encode($askUrl) . ', {
      method:"POST", headers:{"Content-Type":"application/x-www-form-urlencoded"},
      body:"question="+encodeURIComponent(q)+"&order_id="+encodeURIComponent(oid)+"&order_email="+encodeURIComponent(omail)
    }).then(function(r){ return r.json(); }).then(function(j){
      addMsg("svc-bot", j.answer || j.error || "Microservice error.", j.sources || []);
    }).catch(function(){ addMsg("svc-bot", "Network error reaching RAG bridge."); });
  }
  document.getElementById("svc-send").addEventListener("click", sendQ);
  inp.addEventListener("keydown", function(e){ if(e.key==="Enter"){ e.preventDefault(); sendQ(); } });
})();</script>';

		if (str_contains($output, '</body>')) {
			$output = preg_replace('/<\/body>/i', $widget . '</body>', $output, 1);
		} else {
			$output .= $widget;
		}
	}

	private function lookupVerifiedOrder(int $orderId, string $email): array {
		if (!(int)$this->config->get('module_aisupportservice_order_lookup') || $orderId <= 0) {
			return [];
		}
		$langId = (int)$this->config->get('config_language_id');
		$order = $this->db->query("SELECT o.order_id, o.customer_id, o.email, o.total, o.currency_code, o.currency_value, o.date_added, os.name AS status_name
			FROM `" . DB_PREFIX . "order` o
			LEFT JOIN `" . DB_PREFIX . "order_status` os ON (os.order_status_id = o.order_status_id AND os.language_id = '" . $langId . "')
			WHERE o.order_id = '" . $orderId . "' LIMIT 1")->row;
		if (!$order) {
			return ['error' => 'No order found matching #' . $orderId . '.'];
		}
		$isOwner = $this->customer->isLogged() && (int)$order['customer_id'] === (int)$this->customer->getId();
		$emailOk = $email !== '' && strcasecmp(trim((string)$order['email']), trim($email)) === 0;
		if (($email !== '' && !$emailOk) || ($email === '' && !$isOwner)) {
			return ['error' => 'Order #' . $orderId . ' could not be verified. Enter the matching order email address.'];
		}
		return [
			'verified'   => true,
			'order_id'   => (int)$order['order_id'],
			'status'     => (string)($order['status_name'] ?? 'Pending'),
			'total'      => $this->currency->format((float)$order['total'], (string)$order['currency_code'], (float)$order['currency_value']),
			'date_added' => (string)$order['date_added']
		];
	}

	public function ask(): void {
		$json = [];
		if (!(int)$this->config->get('module_aisupportservice_status')) {
			$json['error'] = 'AI Support Microservice is currently disabled.';
		} else {
			$q = mb_substr(trim(html_entity_decode((string)($this->request->post['question'] ?? ''), ENT_QUOTES, 'UTF-8')), 0, 600);
			if ($q === '') {
				$json['error'] = 'Please enter a support question.';
			} else {
				$orderId = (int)($this->request->post['order_id'] ?? 0);
				if ($orderId <= 0 && preg_match('/#?\b(\d{1,9})\b/', $q, $m) && stripos($q, 'order') !== false) {
					$orderId = (int)$m[1];
				}
				$orderEmail = trim(html_entity_decode((string)($this->request->post['order_email'] ?? ''), ENT_QUOTES, 'UTF-8'));
				$orderCtx = $orderId > 0 ? $this->lookupVerifiedOrder($orderId, $orderEmail) : [];

				$base = rtrim((string)$this->config->get('module_aisupportservice_endpoint'), '/') ?: 'http://rag_api:8100';
				$ch = curl_init($base . '/chat');
				curl_setopt_array($ch, [
					CURLOPT_RETURNTRANSFER => true,
					CURLOPT_POST           => true,
					CURLOPT_HTTPHEADER     => [
						'Content-Type: application/json',
						'X-API-Key: ' . (string)$this->config->get('module_aisupportservice_token')
					],
					CURLOPT_POSTFIELDS     => json_encode([
						'question'           => $q,
						'order_context'      => $orderCtx ?: null,
						'provider'           => (string)$this->config->get('module_aisupportservice_provider'),
						'api_key'            => (string)$this->config->get('module_aisupportservice_api_key'),
						'model'              => (string)$this->config->get('module_aisupportservice_model'),
						'embedding_provider' => (string)$this->config->get('module_aisupportservice_embedding_mode'),
						'top_k'              => max(1, min(8, (int)$this->config->get('module_aisupportservice_top_k')))
					]),
					CURLOPT_TIMEOUT        => 15
				]);
				$resp = curl_exec($ch);
				$err = curl_error($ch);
				$code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
				curl_close($ch);

				if ($resp === false || $code >= 400) {
					$json['error'] = 'RAG microservice error: ' . ($err ?: ('HTTP ' . $code));
				} else {
					$decoded = json_decode((string)$resp, true);
					$json = is_array($decoded) ? $decoded : ['error' => 'Invalid microservice response.'];
				}
			}
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}
}
