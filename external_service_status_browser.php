<?php
/*
 * External Service Status Dashboard
 * Loads the published JSON in the visitor's browser. The BC server does not
 * need to connect directly to the external status providers.
 */
$statusJsonUrl = 'https://webgroup718.github.io/external_services/status.json';
$pageTitle = 'External Service Status';
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?></title>
<style>
:root{--ink:#202938;--muted:#64748b;--line:#e2e8f0;--page:#f4f7fb;--green:#16834a;--greenbg:#e8f6ed;--amber:#946200;--amberbg:#fff4d6;--red:#b42318;--redbg:#feeceb;--gray:#596579;--graybg:#edf1f5;--blue:#145da0}
*{box-sizing:border-box}body{margin:0;padding:28px 18px 48px;background:var(--page);color:var(--ink);font:15px/1.5 system-ui,-apple-system,"Segoe UI",sans-serif}
.wrap{max-width:1120px;margin:auto}header{margin-bottom:22px}h1{margin:0 0 6px;font-size:clamp(25px,4vw,34px)}.intro{margin:0;color:var(--muted)}
.toolbar{display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px;margin:18px 0;color:var(--muted);font-size:13px}
button{border:1px solid #cbd5e1;border-radius:7px;padding:8px 13px;background:#fff;color:var(--ink);font:inherit;cursor:pointer}button:disabled{opacity:.6;cursor:wait}
.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(285px,1fr));gap:15px}.card,.message{background:#fff;border:1px solid var(--line);border-radius:11px;padding:18px}.card{box-shadow:0 2px 7px rgba(15,23,42,.035);min-width:0}
.card-head{display:flex;align-items:flex-start;justify-content:space-between;gap:12px}h2{margin:0;font-size:17px}.status{display:inline-flex;align-items:center;gap:6px;border-radius:20px;padding:4px 9px;font-size:12px;font-weight:650;white-space:nowrap}.status:before{content:"";width:7px;height:7px;border-radius:50%;background:currentColor}
.operational{color:var(--green);background:var(--greenbg)}.maintenance,.degraded{color:var(--amber);background:var(--amberbg)}.outage{color:var(--red);background:var(--redbg)}.unknown,.stale{color:var(--gray);background:var(--graybg)}
.meta{margin:10px 0 0;color:var(--muted);font-size:12px;overflow-wrap:anywhere}.card a{color:var(--blue);text-decoration:none}.card a:hover{text-decoration:underline}
.section{margin-top:14px;padding-top:12px;border-top:1px solid #edf0f4}.section h3{margin:0 0 6px;font-size:13px}.section ul{margin:0;padding-left:18px;color:#475569;font-size:13px}.section li+li{margin-top:5px}
.message{color:var(--muted)}.error{color:var(--red)}footer{margin-top:22px;color:var(--muted);font-size:12px}
@media(max-width:520px){body{padding:22px 12px 36px}.card{padding:15px}.card-head{flex-direction:column}}
</style>
</head>
<body>
<main class="wrap">
<header><h1><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?></h1><p class="intro">Current availability information for selected third-party services.</p></header>
<div class="toolbar"><span id="updated">Loading latest status information…</span><button id="refresh" type="button">Refresh status</button></div>
<div id="notice" class="message" role="status">Connecting to the status data source…</div>
<section id="services" class="grid" aria-live="polite"></section>
<footer>Status information is retrieved from providers’ public status pages and may be subject to reporting delays.</footer>
</main>
<script>
(() => {
"use strict";
const DATA_URL = <?= json_encode($statusJsonUrl, JSON_UNESCAPED_SLASHES) ?>;
const servicesEl=document.getElementById("services"),noticeEl=document.getElementById("notice");
const updatedEl=document.getElementById("updated"),refreshButton=document.getElementById("refresh");
function str(v,f=""){return typeof v==="string"||typeof v==="number"?String(v):f}
function el(tag,cls,txt){const n=document.createElement(tag);if(cls)n.className=cls;if(txt!==undefined&&txt!==null)n.textContent=String(txt);return n}
function statusInfo(s){
 const raw=str(s.status||s.indicator||s.status_label,"unknown").toLowerCase();
 if(raw.includes("major")||raw.includes("outage")||raw.includes("critical"))return{label:"Major outage",cls:"outage"};
 if(raw.includes("maintenance"))return{label:"Maintenance",cls:"maintenance"};
 if(raw.includes("degraded")||raw.includes("partial")||raw.includes("minor"))return{label:"Degraded performance",cls:"degraded"};
 if(raw.includes("operational")||raw==="none"||raw==="ok")return{label:"Operational",cls:"operational"};
 return{label:raw==="unknown"?"Status unavailable":raw,cls:"unknown"};
}
function addSection(card,title,items){
 if(!Array.isArray(items)||!items.length)return;
 const section=el("div","section");section.appendChild(el("h3","",title));const ul=document.createElement("ul");
 items.slice(0,10).forEach(item=>{
  let label="";
  if(typeof item==="string")label=item;
  else if(item&&typeof item==="object"){
   label=str(item.name||item.title||item.component||item.incident||item.status);
   if(item.status&&item.name)label+=" — "+str(item.status);
   const detail=item.body||item.description||item.impact;if(detail)label+=(label?": ":"")+str(detail);
  }
  if(label)ul.appendChild(el("li","",label));
 });
 if(ul.children.length){section.appendChild(ul);card.appendChild(section)}
}
function renderService(s){
 const card=el("article","card"),head=el("div","card-head");
 head.appendChild(el("h2","",str(s.name||s.service||s.provider,"Unnamed service")));
 const info=statusInfo(s),fetchState=str(s.fetch_state,"").toLowerCase();let cls=info.cls,label=info.label;
 if(fetchState&&!["ok","success","fresh"].includes(fetchState)){cls="stale";if(fetchState==="stale")label="Last known status";else if(fetchState==="unavailable")label="Status feed unavailable"}
 head.appendChild(el("span","status "+cls,label));card.appendChild(head);
 const link=str(s.url||s.status_url||s.display_url);
 if(link){try{const u=new URL(link);if(["https:","http:"].includes(u.protocol)){const p=el("p","meta"),a=document.createElement("a");a.href=u.href;a.target="_blank";a.rel="noopener noreferrer";a.textContent="View provider status page";p.appendChild(a);card.appendChild(p)}}catch(_){}}
 const checked=str(s.last_checked||s.checked_at||s.last_successful_check||s.updated_at);
 if(checked)card.appendChild(el("p","meta","Last checked: "+checked));
 if(s.error)card.appendChild(el("p","meta","Feed note: "+str(s.error)));
 addSection(card,"Components",s.components);addSection(card,"Active incidents",s.incidents);return card;
}
async function loadStatus(){
 refreshButton.disabled=true;noticeEl.hidden=false;noticeEl.className="message";noticeEl.textContent="Loading status information…";servicesEl.replaceChildren();
 try{
  const response=await fetch(DATA_URL+(DATA_URL.includes("?")?"&":"?")+"t="+Date.now(),{method:"GET",cache:"no-store"});
  if(!response.ok)throw new Error("The status data source returned HTTP "+response.status+".");
  const data=await response.json(),services=Array.isArray(data)?data:(Array.isArray(data.services)?data.services:[]);
  if(!services.length)throw new Error("The JSON loaded, but it does not contain a services list.");
  services.forEach(s=>{if(s&&typeof s==="object")servicesEl.appendChild(renderService(s))});
  const generated=str(data.generated_at||data.last_updated||data.updated_at);
  updatedEl.textContent=generated?"Status data last updated: "+generated:"Status data loaded successfully.";noticeEl.hidden=true;
 }catch(err){
  noticeEl.className="message error";
  noticeEl.textContent="Unable to load external status information. "+(err&&err.message?err.message:"Please try again later.")+" Check that the JSON file is public and the page’s security policy permits browser access to GitHub Pages.";
  updatedEl.textContent="Status data could not be loaded.";
 }finally{refreshButton.disabled=false}
}
refreshButton.addEventListener("click",loadStatus);loadStatus();
})();
</script>
</body>
</html>
