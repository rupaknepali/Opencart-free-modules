<?php
namespace Opencart\Catalog\Controller\Extension\Aisupportrag\Module;
/**
 * Catalog Controller for Option A AI Support Agent (RAG): floating support drawer, ask(), escalate(), rate-limiting.
 */
class Aisupportrag extends \Opencart\System\Engine\Controller {
	private function model(): \Opencart\System\Engine\Proxy {
		$this->load->model('extension/aisupportrag/module/aisupportrag');
		return $this->model_extension_aisupportrag_module_aisupportrag;
	}

	public function footer(string &$route, array &$args, mixed &$output): void {
		if (!(int)$this->config->get('module_aisupportrag_status')) {
			return;
		}
		$title = trim((string)$this->config->get('module_aisupportrag_title'));
		if ($title === '') {
			$title = 'AI Customer Support';
		}
		$disclosure = trim((string)$this->config->get('module_aisupportrag_disclosure'));
		if ($disclosure === '') {
			$disclosure = 'AI Assistant powered by Store Policy RAG.';
		}
		$allowOrder = (int)$this->config->get('module_aisupportrag_order_lookup');
		$lang = 'language=' . $this->config->get('config_language');
		$askUrl = str_replace('&amp;', '&', $this->url->link('extension/aisupportrag/module/aisupportrag.ask', $lang, true));
		$escUrl = str_replace('&amp;', '&', $this->url->link('extension/aisupportrag/module/aisupportrag.escalate', $lang, true));

		$widget = '
<style id="aisupportrag-css">
#aisupportrag-launcher { position:fixed; right:20px; bottom:20px; z-index:9990; border-radius:999px; box-shadow:0 8px 24px rgba(15,23,42,.22); }
#aisupportrag-drawer { display:none; position:fixed; right:20px; bottom:76px; width:370px; max-width:calc(100vw - 32px); z-index:9991; border-radius:14px; overflow:hidden; box-shadow:0 18px 42px rgba(15,23,42,.28); background:#fff; border:1px solid #d0d7de; }
#aisupportrag-msgs { height:290px; overflow-y:auto; padding:12px; background:#f8fafc; font-size:13.5px; }
.rag-msg { margin-bottom:10px; padding:9px 11px; border-radius:10px; line-height:1.45; }
.rag-user { background:#0d6efd; color:#fff; margin-left:36px; }
.rag-bot { background:#fff; color:#1e293b; border:1px solid #e2e8f0; margin-right:24px; }
.rag-cite { display:inline-block; margin-top:6px; margin-right:6px; font-size:11.5px; padding:2px 7px; border-radius:999px; background:#eff6ff; color:#1d4ed8; text-decoration:none; border:1px solid #bfdbfe; }
</style>
<button type="button" id="aisupportrag-launcher" class="btn btn-primary px-3 py-2"><i class="fa-solid fa-headset me-2"></i>' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</button>
<div id="aisupportrag-drawer">
  <div class="bg-primary text-white px-3 py-2 d-flex justify-content-between align-items-center">
    <div><i class="fa-solid fa-robot me-2"></i><strong>' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</strong></div>
    <button type="button" id="aisupportrag-close" class="btn btn-sm btn-light py-0 px-2">&times;</button>
  </div>
  <div class="px-3 py-1 bg-light border-bottom text-muted" style="font-size:11.5px;"><i class="fa-solid fa-circle-info me-1"></i>' . htmlspecialchars($disclosure, ENT_QUOTES, 'UTF-8') . '</div>
  <div id="aisupportrag-msgs">
    <div class="rag-msg rag-bot">Hi! Ask me about shipping, returns, product details' . ($allowOrder ? ', or verify an order below' : '') . '.</div>
  </div>' . ($allowOrder ? '
  <div class="px-2 py-2 bg-white border-top">
    <div class="row g-1">
      <div class="col-4"><input type="number" id="rag-order-id" class="form-control form-control-sm" placeholder="Order #"/></div>
      <div class="col-8"><input type="email" id="rag-order-email" class="form-control form-control-sm" placeholder="Order Email (to check status)"/></div>
    </div>
  </div>' : '') . '
  <div class="p-2 bg-white border-top">
    <div class="input-group input-group-sm">
      <input type="text" id="rag-input" class="form-control" placeholder="Ask a support question..."/>
      <button type="button" id="rag-send" class="btn btn-primary"><i class="fa-solid fa-paper-plane"></i></button>
    </div>
    <div class="d-flex justify-content-between align-items-center mt-1">
      <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none rag-quick" data-q="What is your return policy?">Return Policy</button>
      <button type="button" id="rag-escalate-btn" class="btn btn-link btn-sm p-0 text-danger text-decoration-none"><i class="fa-solid fa-user-tie me-1"></i>Talk to a Human</button>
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
    }).catch(function(){
      appendMsg("rag-bot", "Network error while contacting support.");
    });
  }
  document.getElementById("rag-send").addEventListener("click", function(){ sendQ(); });
  inp.addEventListener("keydown", function(e){ if(e.key === "Enter"){ e.preventDefault(); sendQ(); } });
  document.querySelectorAll(".rag-quick").forEach(function(b){
    b.addEventListener("click", function(){ sendQ(b.dataset.q); });
  });
  document.getElementById("rag-escalate-btn").addEventListener("click", function(){
    var omail = (document.getElementById("rag-order-email") || {}).value || "";
    var note = prompt("Enter your email or brief note for our support team:", omail);
    if (note === null) return;
    fetch(' . json_encode($escUrl) . ', {
      method: "POST",
      headers: {"Content-Type": "application/x-www-form-urlencoded"},
      body: "note=" + encodeURIComponent(note)
    }).then(function(r){ return r.json(); }).then(function(j){
      appendMsg("rag-bot", j.message || "Your request has been escalated to a human agent.");
    });
  });
})();</script>';

		if (str_contains($output, '</body>')) {
			$output = preg_replace('/<\/body>/i', $widget . '</body>', $output, 1);
		} else {
			$output .= $widget;
		}
	}

	public function ask(): void {
		$json = [];
		if (!(int)$this->config->get('module_aisupportrag_status')) {
			$json['error'] = 'AI Customer Support is currently disabled.';
		} else {
			$limit = max(1, (int)$this->config->get('module_aisupportrag_rate_limit'));
			$now = time();
			$hits = array_values(array_filter((array)($this->session->data['aisupportrag_hits'] ?? []), static fn($t) => ($now - (int)$t) < 60));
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
					$orderCtx = $orderId > 0 ? $m->lookupVerifiedOrder($orderId, $orderEmail) : [];
					$chunks = $orderCtx ? [] : $m->retrieveChunks($question, $topK);
					$res = $m->generateAnswer($question, $chunks, $orderCtx);

					$sources = [];
					$seen = [];
					foreach ($chunks as $c) {
						$key = $c['title'] . '|' . $c['url'];
						if (!isset($seen[$key])) {
							$seen[$key] = true;
							$sources[] = ['title' => $c['title'], 'url' => $c['url']];
						}
					}

					$m->logInteraction($res['provider'], $question, $res['answer'], $sources, !empty($orderCtx['verified']) ? $orderId : 0, 0);
					$json = [
						'answer'   => $res['answer'],
						'sources'  => $sources,
						'provider' => $res['provider']
					];
				}
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function escalate(): void {
		$note = trim(html_entity_decode((string)($this->request->post['note'] ?? ''), ENT_QUOTES, 'UTF-8'));
		$m = $this->model();
		$m->logInteraction('escalation', 'Human Escalation Request: ' . $note, 'Escalated to store support team.', [], 0, 1);

		$supportEmail = trim((string)$this->config->get('module_aisupportrag_support_email'));
		if ($supportEmail === '') {
			$supportEmail = (string)$this->config->get('config_email');
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode([
			'message' => 'Ticket logged! Our support team (' . $supportEmail . ') has received your request.'
		]));
	}
}
