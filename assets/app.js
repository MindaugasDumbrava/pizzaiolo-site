(function(){
"use strict";
var KEY="pizzaiolo_cart_v1", LANG=document.body.dataset.lang, PAGE=document.body.dataset.page;
var cart=[];
try{cart=JSON.parse(localStorage.getItem(KEY)||"[]");if(!Array.isArray(cart))cart=[]}catch(e){cart=[]}
function save(){try{localStorage.setItem(KEY,JSON.stringify(cart))}catch(e){}}
function eur(v){return v.toFixed(2).replace(".",",")+" €"}
function total(){return cart.reduce(function(a,l){return a+l.price*l.qty},0)}
function count(){return cart.reduce(function(a,l){return a+l.qty},0)}
function bar(){
  var b=document.getElementById("cartbar"); if(!b)return;
  var n=count(); b.hidden=n===0;
  document.getElementById("cc").textContent=n; document.getElementById("ct").textContent=eur(total());
}
var tt;
function toast(){
  var t=document.getElementById("toast"); if(!t)return;
  t.textContent=t.dataset.msg; t.classList.add("on"); clearTimeout(tt); tt=setTimeout(function(){t.classList.remove("on")},1400);
}
function qtyOf(id,size){return cart.reduce(function(a,x){return a+(x.id===id&&x.size===size?x.qty:0)},0)}
function rmKey(l){return (l.rm||[]).join(",")}
function addLine(id,size,price,name,rm,rmn){
  var k=rm.join(","),l=cart.find(function(x){return x.id===id&&x.size===size&&rmKey(x)===k});
  if(l)l.qty=Math.min(l.qty+1,20);
  else cart.push({id:id,size:size,price:price,name:name,qty:1,rm:rm,rmn:rmn});
  save();bar();syncCards();toast();
  var cb=document.getElementById("cartbar");if(cb){cb.classList.remove("bump");void cb.offsetWidth;cb.classList.add("bump")}
}
// "remove ingredients" sheet
var sh=document.getElementById("sheet"),shBtn=null,shLast=null;
function eurS(v){return eur(v)}
function openSheet(b,art){
  shBtn=b;shLast=document.activeElement;
  var list=JSON.parse(art.dataset.rm),ul=sh.querySelector(".sh-l"),d=art.querySelector("p:not(.cust)");
  sh.querySelector("#sh-t").textContent=b.dataset.name;
  sh.querySelector(".sh-s").textContent=d?d.textContent:"";
  sh.querySelector(".sh-pr").textContent=eurS(parseFloat(b.dataset.price));
  ul.innerHTML="";
  list.forEach(function(x){
    var li=document.createElement("li");
    li.innerHTML='<label><input type="checkbox" checked><span></span></label>';
    var cbx=li.querySelector("input");cbx.value=x[0];cbx.dataset.n=x[1];li.querySelector("span").textContent=x[1];
    ul.appendChild(li);
  });
  sh.hidden=false;document.documentElement.classList.add("noscroll");
  requestAnimationFrame(function(){sh.classList.add("on")});
  var f=ul.querySelector("input");if(f)f.focus({preventScroll:true});
}
function closeSheet(){
  if(!sh||sh.hidden)return;
  sh.classList.remove("on");document.documentElement.classList.remove("noscroll");
  setTimeout(function(){sh.hidden=true},200);
  if(shLast&&shLast.focus)shLast.focus({preventScroll:true});
}
if(sh){
  sh.addEventListener("click",function(e){
    if(e.target.closest("[data-close]")){closeSheet();return}
    if(e.target.closest(".sh-add")&&shBtn){
      var rm=[],rmn=[];
      sh.querySelectorAll(".sh-l input").forEach(function(c){if(!c.checked){rm.push(c.value);rmn.push(c.dataset.n)}});
      var b=shBtn;closeSheet();
      addLine(b.dataset.id,b.dataset.size,parseFloat(b.dataset.price),b.dataset.name,rm,rmn);
      b.classList.add("ok");setTimeout(function(){b.classList.remove("ok")},700);
    }
  });
  document.addEventListener("keydown",function(e){if(e.key==="Escape")closeSheet()});
}
function syncCards(){
  document.querySelectorAll(".add").forEach(function(b){
    var q=qtyOf(b.dataset.id,b.dataset.size),w=b.parentNode;
    if(!w.classList.contains("addw")){
      var nw=document.createElement("div");nw.className="addw";b.parentNode.insertBefore(nw,b);
      var st=document.createElement("div");st.className="stp";
      st.innerHTML='<button type="button" class="sub" aria-label="−">−</button><span class="num2"></span><button type="button" class="plus" aria-label="+">+</button>';
      var m=st.querySelector(".sub"),pl=st.querySelector(".plus");
      m.dataset.id=pl.dataset.id=b.dataset.id;m.dataset.size=pl.dataset.size=b.dataset.size;
      nw.appendChild(b);nw.appendChild(st);w=nw;
    }
    w.querySelector(".num2").textContent=q||"";
    w.classList.toggle("has",q>0);
  });
}
document.addEventListener("click",function(e){
  var sb=e.target.closest&&e.target.closest(".sub");
  if(sb){var i=-1;cart.forEach(function(x,j){if(x.id===sb.dataset.id&&x.size===sb.dataset.size)i=j});if(i>-1){cart[i].qty--;if(cart[i].qty<1)cart.splice(i,1);save();bar();syncCards()}return}
  var b=e.target.closest&&e.target.closest(".add");
  if(!b){var pb=e.target.closest&&e.target.closest(".plus");if(pb)b=document.querySelector('.add[data-id="'+pb.dataset.id+'"][data-size="'+pb.dataset.size+'"]')}
  if(!b)return;
  var art=b.closest("article");
  if(sh&&art&&art.dataset.rm){openSheet(b,art);return}
  addLine(b.dataset.id,b.dataset.size,parseFloat(b.dataset.price),b.dataset.name,[],[]);
  b.classList.add("ok");setTimeout(function(){b.classList.remove("ok")},700);
});
bar();syncCards();
// open/closed badge
var ob=document.querySelector(".openbadge");
if(ob){var d=new Date(),n=d.getHours()*60+d.getMinutes(),p=function(x){var a=x.split(":");return +a[0]*60+ +a[1]},on=n>=p(ob.dataset.opens)&&n<p(ob.dataset.closes);
  ob.textContent=on?ob.dataset.open:ob.dataset.closed;ob.classList.add(on?"on":"off");ob.hidden=false}
// header shadow
var hdr=document.querySelector(".hdr");
function onScroll(){if(hdr)hdr.classList.toggle("sc",window.scrollY>8)}
window.addEventListener("scroll",onScroll,{passive:true});onScroll();
// reveal on scroll
var rv=document.querySelectorAll(".rv");
if("IntersectionObserver" in window){
  var io=new IntersectionObserver(function(es){es.forEach(function(e){if(e.isIntersecting){e.target.classList.add("in");io.unobserve(e.target)}})},{rootMargin:"0px 0px -40px 0px"});
  rv.forEach(function(el){io.observe(el)});
  // active menu chip
  var chips=document.querySelectorAll(".chips a");
  if(chips.length){
    var map={};chips.forEach(function(a){map[a.getAttribute("href").slice(1)]=a});
    var so=new IntersectionObserver(function(es){es.forEach(function(e){if(e.isIntersecting){chips.forEach(function(a){a.classList.remove("on")});var a=map[e.target.id];if(a){a.classList.add("on");a.scrollIntoView({inline:"center",block:"nearest",behavior:"smooth"})}}})},{rootMargin:"-45% 0px -50% 0px"});
    document.querySelectorAll(".msec").forEach(function(s){so.observe(s)});
  }
}else{rv.forEach(function(el){el.classList.add("in")})}

if(PAGE==="order"){
  var lines=document.getElementById("lines"),form=document.getElementById("ordform");
  function render(){
    var has=cart.length>0;
    document.getElementById("empty").hidden=has; document.getElementById("ordwrap").hidden=!has;
    lines.innerHTML="";
    cart.forEach(function(l,i){
      var li=document.createElement("li");
      li.innerHTML='<span class="ln"></span><span class="lp"></span><span class="qty"><button type="button" data-d="-1" aria-label="−">−</button><span></span><button type="button" data-d="1" aria-label="+">+</button></span><button type="button" class="rm"></button>';
      li.querySelector(".ln").textContent=l.name;
      if(l.rmn&&l.rmn.length){var sm=document.createElement("small");sm.className="wo";sm.textContent=sh.dataset.without+": "+l.rmn.join(", ");li.querySelector(".ln").appendChild(sm)}
      li.querySelector(".lp").textContent=eur(l.price*l.qty);
      li.querySelector(".qty span").textContent=l.qty;
      li.querySelector(".rm").textContent=form.dataset.remove;
      li.dataset.i=i; lines.appendChild(li);
    });
    document.getElementById("sum").textContent=eur(total());
  }
  lines.addEventListener("click",function(e){
    var li=e.target.closest("li"); if(!li)return; var i=+li.dataset.i, l=cart[i];
    if(e.target.dataset.d){l.qty+=+e.target.dataset.d; if(l.qty<1)cart.splice(i,1); if(l&&l.qty>20)l.qty=20}
    else if(e.target.classList.contains("rm"))cart.splice(i,1);
    else return;
    save();render();bar();
  });
  var tm=form.elements.time,slots=document.getElementById("slots");
  function hm(x){var h=Math.floor(x/60),m=x%60;return (h<10?"0":"")+h+":"+(m<10?"0":"")+m}
  function mins(t){var p=t.split(":");return +p[0]*60+ +p[1]}
  function buildSlots(){
    slots.innerHTML="";tm.value="";
    var d=new Date(),now=d.getHours()*60+d.getMinutes(),o=mins(form.dataset.opens),c=mins(form.dataset.closes);
    var start=Math.max(o,Math.ceil((now+25)/15)*15);
    for(var x=start;x<=c-15;x+=15){
      var b=document.createElement("button");b.type="button";b.className="slot";b.textContent=hm(x);b.setAttribute("role","radio");b.setAttribute("aria-checked","false");slots.appendChild(b);
    }
    if(!slots.children.length){var n=document.createElement("p");n.className="note";n.textContent=form.dataset.noslots;slots.appendChild(n)}
  }
  slots.addEventListener("click",function(e){
    var b=e.target.closest(".slot");if(!b)return;
    [].forEach.call(slots.querySelectorAll(".slot"),function(x){x.classList.remove("on");x.setAttribute("aria-checked","false")});
    b.classList.add("on");b.setAttribute("aria-checked","true");tm.value=b.textContent;
  });
  form.addEventListener("change",function(e){if(e.target.name==="when"){var on=e.target.value==="time";slots.hidden=!on;if(on)buildSlots();else tm.value=""}});
  form.addEventListener("submit",function(e){
    e.preventDefault();
    var msg=document.getElementById("formmsg"); msg.textContent="";
    if(!form.checkValidity()){form.reportValidity();return}
    if(form.elements.when.value==="time"&&!tm.value){msg.textContent=form.dataset.pickerr;slots.scrollIntoView({block:"center"});return}
    var btn=form.querySelector("button[type=submit]"),label=btn.textContent;
    btn.disabled=true;btn.textContent=form.dataset.sending;
    var payload={
      name:form.elements.name.value.trim(),phone:form.elements.phone.value.trim(),
      when:form.elements.when.value,time:tm.value,comment:form.elements.comment.value.trim(),
      website:form.elements.website.value,lang:LANG,
      items:cart.map(function(l){return{id:l.id,size:l.size,qty:l.qty,rm:l.rm||[]}})
    };
    fetch(form.action,{method:"POST",headers:{"Content-Type":"application/json"},body:JSON.stringify(payload)})
      .then(function(r){return r.json().then(function(j){return{ok:r.ok&&j.ok,j:j}})})
      .then(function(x){
        if(!x.ok)throw 0;
        cart=[];save();bar();
        document.getElementById("ordwrap").hidden=true;document.getElementById("done").hidden=false;if(x.j.no){var on=document.getElementById("ordno");if(on){on.querySelector("b").textContent=x.j.no;on.hidden=false}}window.scrollTo(0,0);
      })
      .catch(function(){
        var body=cart.map(function(l){return l.qty+"x "+l.name+(l.rmn&&l.rmn.length?" ("+sh.dataset.without+": "+l.rmn.join(", ")+")":"")+" - "+eur(l.price*l.qty)}).join("\n")+"\n\n"+eur(total())+"\n\n"+payload.name+"\n"+payload.phone+"\n"+(payload.when==="time"?payload.time:"ASAP")+"\n"+payload.comment;
        msg.textContent=form.dataset.err+" ";
        var a=document.createElement("a");a.href="mailto:"+form.dataset.mail+"?subject="+encodeURIComponent("Order: "+payload.name)+"&body="+encodeURIComponent(body);
        a.textContent=form.dataset.mail;msg.appendChild(a);
        btn.disabled=false;btn.textContent=label});
  });
  render();
}
})();
