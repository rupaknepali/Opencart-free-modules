<?php
/**
 * Catalog Controller for Option A AI Support Agent (RAG) on OpenCart 3.0.x.
 */
class ControllerExtensionModuleAisupportrag extends Controller {
	private function model() {
		$this->load->model('extension/module/aisupportrag');
		return $this->model_extension_module_aisupportrag;
	}

	public function footer(&$route, &$data, &$output): void {
		if (!(int)$this->config->get('module_aisupportrag_status')) {
			return;
		}
		$title = trim((string)$this->config->get('module_aisupportrag_title'));
		if ($title === '') $title = 'AI Customer Support';
		$disclosure = trim((string)$this->config->get('module_aisupportrag_disclosure'));
		if ($disclosure === '') $disclosure = 'AI Assistant powered by Store Policy RAG.';
		$allowOrder = (int)$this->config->get('module_aisupportrag_order_lookup');
		$askUrl = html_entity_decode($this->url->link('extension/module/aisupportrag/ask', '', true), ENT_QUOTES, 'UTF-8');
		$escUrl = html_entity_decode($this->url->link('extension/module/aisupportrag/escalate', '', true), ENT_QUOTES, 'UTF-8');

		$widget = '
<style id="aisupportrag-css">
#aisupportrag-launcher { position:fixed; right:20px; bottom:20px; z-index:9990; border-radius:999px; box-shadow:0 8px 24px rgba(15,23,42,.22); padding:9px 16px; }
#aisupportrag-drawer { display:none; position:fixed; right:20px; bottom:72px; width:360px; max-width:calc(100vw - 32px); z-index:9991; border-radius:10px; overflow:hidden; box-shadow:0 18px 42px rgba(15,23,42,.28); background:#fff; border:1px solid #d0d7de; }
#aisupportrag-msgs { height:270px; overflow-y:auto; padding:12px; background:#f8fafc; font-size:13px; }
.rag-msg { margin-bottom:10px; padding:9px 11px; border-radius:8px; line-height:1.45; }
.rag-user { background:#23a1d1; color:#fff; margin-left:36px; }
.rag-bot { background:#fff; color:#222; border:1px solid #e2e8f0; margin-right:24px; }
.rag-cite { display:inline-block; margin-top:6px; margin-right:6px; font-size:11px; padding:2px 7px; border-radius:999px; background:#eff6ff; color:#1d4ed8; border:1px solid #bfdbfe; }
</style>
<button type="button" id="aisupportrag-launcher" class="btn btn-primary"><i class="fa fa-comments"></i> ' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</button>
<div id="aisupportrag-drawer">
  <div style="background:#23a1d1;color:#fff;padding:10px 14px;display:flex;justify-content:space-between;align-items:center;">
    <strong><i class="fa fa-android"></i> ' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</strong>
    <button type="button" id="aisupportrag-close" class="btn btn-xs btn-default">&times;</button>
  </div>
  <div style="padding:5px 12px;background:#f5f5f5;border-bottom:1px solid #ddd;color:#666;font-size:11px;"><i class="fa fa-info-circle"></i> ' . htmlspecialchars($disclosure, ENT_QUOTES, 'UTF-8') . '</div>
  <div id="aisupportrag-msgs"><div class="rag-msg rag-bot">Hi! Ask me about store policies, shipping, products' . ($allowOrder ? ', or verify an order below' : '') . '.</div></div>' . ($allowOrder ? '
  <div style="padding:6px 10px;background:#fff;border-top:1px solid #eee;">
    <div class="row" style="margin:0 -4px;">
      <div class="col-xs-4" style="padding:0 4px;"><input type="number" id="rag-order-id" class="form-control input-sm" placeholder="Order #"/></div>
      <div class="col-xs-8" style="padding:0 4px;"><input type="email" id="rag-order-email" class="form-control input-sm" placeholder="Order Email"/></div>
    </div>
  </div>' : '') . '
  <div style="padding:8px 10px;background:#fff;border-top:1px solid #ddd;">
    <div class="input-group input-group-sm">
      <input type="text" id="rag-input" class="form-control" placeholder="Ask a support question..."/>
      <span class="input-group-btn"><button type="button" id="rag-send" class="btn btn-primary"><i class="fa fa-paper-plane"></i></button></span>
    </div>
    <div style="margin-top:6px;display:flex;justify-content:space-between;font-size:12px;">
      <a href="#" class="rag-quick" data-q="What is your return policy?">Return Policy</a>
      <a href="#" id="rag-escalate-btn" class="text-danger"><i class="fa fa-user"></i> Talk to a Human</a>
    </div>
  </div>
</div>
<script type="text/javascript">(function(){
  var drawer = document.getElementById("aisupportrag-drawer");
  var msgs = document.getElementById("aisupportrag-msgs");
  var inp = document.getElementById("rag-input");
  function escHtml(s){ var d=document.createElement("div"); d.textContent=s||""; return d.innerHTML; }
  function appendMsg(cls, text, cites){
    var div = document.createElement("div");
    div.className = "rag-msg " + cls;
    div.innerHTML = escHtml(text).replace(/\n/g, "<br>");
    if (cites && cites.length) {
      var wrap = document.createElement("div");
      cites.forEach(function(c){
        var a = document.createElement("a");
        a.className = "rag-cite";
        a.textContent = "Source: " + c.title;
        a.href = c.url || "#";
        wrap.appendChild(a);
      });
      div.appendChild(wrap);
    }
    msgs.appendChild(div);
    msgs.scrollTop = msgs.scrollHeight;
  }
  document.getElementById("aisupportrag-launcher").addEventListener("click", function(){
    drawer.style.display = drawer.style.display === "block" ? "none" : "block";
  });
  document.getElementById("aisupportrag-close").addEventListener("click", function(){
    drawer.style.display = "none";
  });
  function sendQ(q){
    q = (q || inp.value || "").trim();
    if (!q) return;
    inp.value = "";
    appendMsg("rag-user", q);
    var oid = (document.getElementById("rag-order-id") || {}).value || "";
    var omail = (document.getElementById("rag-order-email") || {}).value || "";
    fetch(' . json_encode($askUrl) . ', {
      method: "POST",
      headers: {"Content-Type": "application/x-www-form-urlencoded"},
      body: "question=" + encodeURIComponent(q) + "&order_id=" + encodeURIComponent(oid) + "&order_email=" + encodeURIComponent(omail)
    }).then(function(r){ return r.json(); }).then(function(j){
      appendMsg("rag-bot", j.answer || j.error || "Sorry, something went wrong.", j.sources || []);
    }).catch(function(){ appendMsg("rag-bot", "Network error while contacting support."); });
  }
  document.getElementById("rag-send").addEventListener("click", function(){ sendQ(); });
  inp.addEventListener("keydown", function(e){ if(e.key === "Enter"){ e.preventDefault(); sendQ(); } });
  document.querySelectorAll(".rag-quick").forEach(function(b){ b.addEventListener("click", function(e){ e.preventDefault(); sendQ(b.dataset.q); }); });
  document.getElementById("rag-escalate-btn").addEventListener("click", function(e){
    e.preventDefault();
    var omail = (document.getElementById("rag-order-email") || {}).value || "";
    var note = prompt("Enter your email or brief note for our support team:", omail);
    if (note === null) return;
    fetch(' . json_encode($escUrl) . ', {
      method: "POST",
      headers: {"Content-Type": "application/x-www-form-urlencoded"},
      body: "note=" + encodeURIComponent(note)
    }).then(function(r){ return r.json(); }).then(function(j){ appendMsg("rag-bot", j.message || "Request escalated."); });
  });
})();</script>';

		if (strpos($output, '</body>') !== false) {
			$output = preg_replace('/<\/body>/i', $widget . '</body>', $output, 1);
		} else {
			$output .= $widget;
		}
	}

	public function ask(): void {
		$json = array();
		if (!(int)$this->config->get('module_aisupportrag_status')) {
			$json['error'] = 'AI Customer Support is currently disabled.';
		} else {
			$limit = max(1, (int)$this->config->get('module_aisupportrag_rate_limit'));
			$now = time();
			$hits = array_values(array_filter((array)($this->session->data['aisupportrag_hits'] ?? array()), function ($t) use ($now) {
				return ($now - (int)$t) < 60;
			}));
			if (count($hits) >= $limit) {
				$json['error'] = 'Rate limit exceeded. Please wait a minute before sending another question.';
			} else {
				$hits[] = $now;
				$this->session->data['aisupportrag_hits'] = $hits;

				$question = trim(html_entity_decode((string)($this->request->post['question'] ?? ''), ENT_QUOTES, 'UTF-8'));
				$question = mb_substr($question, 0, 600);
				if ($question === '') {
					$json['error'] = 'Please enter a support question.';
				} else {
					$orderId = (int)($this->request->post['order_id'] ?? 0);
					if ($orderId <= 0 && preg_match('/#?\b(\d{1,9})\b/', $question, $m) && stripos($question, 'order') !== false) {
						$orderId = (int)$m[1];
					}
					$orderEmail = trim(html_entity_decode((string)($this->request->post['order_email'] ?? ''), ENT_QUOTES, 'UTF-8'));

					$m = $this->model();
					$topK = max(1, min(8, (int)$this->config->get('module_aisupportrag_top_k')));
					$orderCtx = $orderId > 0 ? $m->lookupVerifiedOrder($orderId, $orderEmail) : array();
					$chunks = $orderCtx ? array() : $m->retrieveChunks($question, $topK);
					$res = $m->generateAnswer($question, $chunks, $orderCtx);

					$sources = array();
					$seen = array();
					foreach ($chunks as $c) {
						$key = $c['title'] . '|' . $c['url'];
						if (!isset($seen[$key])) {
							$seen[$key] = true;
							$sources[] = array('title' => $c['title'], 'url' => $c['url']);
						}
					}

					$m->logInteraction($res['provider'], $question, $res['answer'], $sources, !empty($orderCtx['verified']) ? $orderId : 0, 0);
					$json = array('answer' => $res['answer'], 'sources' => $sources, 'provider' => $res['provider']);
				}
			}
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function escalate(): void {
		$note = trim(html_entity_decode((string)($this->request->post['note'] ?? ''), ENT_QUOTES, 'UTF-8'));
		$this->model()->logInteraction('escalation', 'Human Escalation Request: ' . $note, 'Escalated to store support team.', array(), 0, 1);
		$supportEmail = trim((string)$this->config->get('module_aisupportrag_support_email'));
		if ($supportEmail === '') $supportEmail = (string)$this->config->get('config_email');
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode(array('message' => 'Ticket logged! Our support team (' . $supportEmail . ') has received your request.')));
	}
}
