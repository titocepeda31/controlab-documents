(()=>{'use strict';
const $=id=>document.getElementById(id);
const el=(tag,cls='',txt='')=>{const e=document.createElement(tag);e.className=cls;e.textContent=txt;return e;};
let csrf='',defs=[],active=null,uuid=null,busy=false,saved=false,technicalUserId=null,technicalRole=null;
function notice(t){$('notice').textContent=t;}
async function api(path,body){
 const opt={credentials:'same-origin',cache:'no-store'};
 if(body!==undefined){opt.method='POST';opt.headers={'Content-Type':'application/json','X-CSRF-Token':csrf};opt.body=JSON.stringify({...body,csrf});}
 const r=await fetch('./api'+path,opt);const v=await r.json();if(!r.ok)throw Error(v.error||'Error de servidor');return v;
}
function field(f){
 const wrap=el('label','form-label d-block mb-2',f.label+(f.unit?' ('+f.unit+')':''));
 const i=el(f.type==='select'?'select':'input',f.type==='select'?'form-select':'form-control');
 if(f.type==='select'){for(const v of ['' ,...f.options]){const o=el('option','',v||'Seleccionar');o.value=v;i.append(o);}}
 else{i.type='text';i.inputMode=f.type==='decimal'?'decimal':'text';if(f.max_length)i.maxLength=f.max_length;}
 i.required=!!f.required;i.dataset.field=f.key;wrap.append(i);return wrap;
}
function table(t,onEdit=invalidate){
 const section=el('section','border rounded p-3 mb-3');section.dataset.table=t.key;
 section.append(el('h2','h3',t.label));const rows=el('div','technical-rows');section.append(rows);
 const add=el('button','btn btn-outline-secondary btn-sm','Agregar lectura');add.type='button';
 function controls(){add.disabled=rows.children.length>=t.max_rows;for(const b of rows.querySelectorAll('.remove-row'))b.disabled=rows.children.length<=t.min_rows;}
 function append(){if(rows.children.length>=t.max_rows)return;const preset=t.fixed_rows?.[rows.children.length];const row=el('div','border-bottom py-2');row.dataset.row='1';
  const grid=el('div','row g-2');for(const f of t.campos){const c=el('div',t.campos.length>5?'col-6 col-md-4':'col-md');const w=field(f);if(preset&&Object.hasOwn(preset,f.key)){const i=w.querySelector('[data-field]');i.value=preset[f.key];i.readOnly=true;}c.append(w);grid.append(c);}
  const del=el('button','btn btn-sm btn-link text-danger remove-row','Quitar lectura');del.type='button';del.onclick=()=>{if(rows.children.length>t.min_rows){row.remove();controls();onEdit();}};
  row.append(grid);if(!t.fixed_rows)row.append(del);rows.append(row);controls();onEdit();}
 add.onclick=append;if(!t.fixed_rows)section.append(add);for(let i=0;i<t.min_rows;i++)append();return section;
}
function invalidate(){if(saved)return;$('output').replaceChildren();}
function render(){active=defs.find(d=>d.id===$('definition').value);$('fields').replaceChildren();$('tables').replaceChildren();
 if(!active)return;if(active.referencia_consultada)$('fields').append(el('p','alert alert-warning',active.referencia_consultada+(active.ensayo_codigo==='S01'?' — Solo muestras mixtas y corte de 10, 20, 25, 50 u 80 mm.':'')));for(const f of active.campos)$('fields').append(field(f));if(active.ensayo_codigo==='S13'){const b=el('button','btn btn-outline-primary mb-3','Recuperar Proctor guardado');b.type='button';b.onclick=loadCbrProctor;$('fields').append(b);}for(const t of active.tablas)$('tables').append(table(t));syncTables();invalidate();}
function syncTables(){
 if(!active)return;
 for(const t of active.tablas){if(!t.enabled_when)continue;
  const section=[...$('tables').querySelectorAll('[data-table]')].find(e=>e.dataset.table===t.key);
  if(!section)continue;
  const field=$('fields').querySelector('[data-field="'+t.enabled_when.key+'"]');
  const hide=field.value!==t.enabled_when.value;
  section.hidden=hide;
  for(const i of section.querySelectorAll('input,select'))i.disabled=hide;
 }
}
async function loadCbrProctor(){
 if(busy||uuid)return;
 const fields=$('fields');const get=k=>fields.querySelector('[data-field="'+k+'"]');
 const sample=$('sample').value,id=get('proctor_id').value;
 if(!sample||!id){notice('Indica ID de muestra en Guardar borrador e ID de resultado Proctor. Disponible solo en entorno de pruebas.');return;}
 try{const v=await api('/ensayos-tecnicos/cbr-proctor',{muestra_id:sample,resultado_id:id});
 if(active.ensayo_codigo!=='S13'||get('proctor_id')?.value!==id||$('sample').value!==sample||uuid)return;
 for(const key of ['energia','metodo','dmcs','ho'])get(key).value=v[key];
 invalidate();notice('Proctor #'+v.resultado_id+' v'+v.version+' recuperado (piloto).');
 }catch(e){notice(e.message);}
}
function read(root){return Object.fromEntries([...root.querySelectorAll('[data-field]')].map(i=>[i.dataset.field,i.value.trim()]));}
function input(){return {definicion_id:active.id,entrada:{campos:read($('fields')),tablas:Object.fromEntries([...$('tables').querySelectorAll('[data-table]')].map(t=>[t.dataset.table,t.hidden?[]:[...t.querySelectorAll('[data-row]')].map(read)]))}};}
function show(v){$('output').replaceChildren(el('h2','h3','Resultados preliminares'));
 for(const [k,n] of Object.entries(v.resultados))$('output').append(el('p','mb-1',k.replace('_',' ')+' : '+(n===null?'No determinado':typeof n==='number'?n.toLocaleString('es-CL',{maximumFractionDigits:6})+' '+(v.unidades?.[k]??'%'):String(n))));
 if(v.curva)renderCurve(v.curva);
 if(v.probetas_cbr)renderCbr(v);
 if(v.compactacion)renderCompaction(v);
 if(v.lecturas_densidad)renderDensityRows(v.lecturas_densidad);
 if(v.determinaciones)renderAtterberg(v);
 for(const w of v.avisos||[])$('output').append(el('p','alert alert-warning',w));
 $('output').append(el('p','text-secondary small','No constituye un resultado normativo aprobado.'));}
function technicalTable(headers,rows){
 const wrap=el('div','table-responsive');const t=el('table','table table-sm');const h=el('tr');for(const x of headers)h.append(el('th','',x));const head=el('thead');head.append(h);t.append(head);const body=el('tbody');
 for(const row of rows){const r=el('tr');for(const x of row)r.append(el('td','',typeof x==='number'?x.toLocaleString('es-CL',{maximumFractionDigits:3}):String(x??'—')));body.append(r);}t.append(body);wrap.append(t);$('output').append(wrap);
}
function renderDensityRows(rows){technicalTable(['Lectura','Masa seca (g)','Volumen (cm³)','Densidad seca (kg/m³)'],rows.map(p=>[p.lectura,p.masa_suelo_g,p.volumen_cm3,p.densidad_seca_kg_m3]));}
function renderCompaction(v){
 const pts=v.compactacion;
 technicalTable(['Lectura','H1 (%)','H2 (%)','H media (%)','D. húmeda (kg/m³)','D. seca (kg/m³)'],pts.map(p=>[p.lectura,p.humedad_1_pct,p.humedad_2_pct,p.humedad_pct,p.densidad_humeda_redondeada_kg_m3,p.densidad_seca_redondeada_kg_m3]));
 const all=v.pico_estimado?[...pts,v.pico_estimado]:pts;
 const xmin=Math.min(...all.map(p=>p.humedad_pct)),xmax=Math.max(...all.map(p=>p.humedad_pct));
 const min=Math.min(...all.map(p=>p.densidad_seca_kg_m3)),max=Math.max(...all.map(p=>p.densidad_seca_kg_m3));
 const margin=Math.max(20,(max-min)*.12),lo=min-margin,hi=max+margin;
 const x=w=>66+539*(w-xmin)/(xmax-xmin),y=d=>270-240*(d-lo)/(hi-lo);
 const ns='http://www.w3.org/2000/svg',svg=document.createElementNS(ns,'svg');svg.setAttribute('viewBox','0 0 640 320');svg.setAttribute('width','100%');svg.setAttribute('role','img');svg.setAttribute('aria-label','Curva de compactación: puntos medidos y pico estimado');
 const mk=(tag,attrs,txt)=>{const node=document.createElementNS(ns,tag);for(const [k,val] of Object.entries(attrs))node.setAttribute(k,String(val));if(txt!==undefined)node.textContent=txt;svg.append(node);};
 for(let i=0;i<=5;i++){const d=lo+(hi-lo)*i/5,w=xmin+(xmax-xmin)*i/5;mk('line',{x1:66,x2:605,y1:y(d),y2:y(d),stroke:'#aaa','stroke-opacity':'.4'});mk('text',{x:58,y:y(d)+4,'text-anchor':'end','font-size':10,fill:'currentColor'},Math.round(d));mk('text',{x:x(w),y:288,'text-anchor':'middle','font-size':10,fill:'currentColor'},w.toFixed(1)+'%');}
 mk('polyline',{points:pts.map(p=>x(p.humedad_pct)+','+y(p.densidad_seca_kg_m3)).join(' '),fill:'none',stroke:'#167e72','stroke-width':2});
 for(const p of pts)mk('circle',{cx:x(p.humedad_pct),cy:y(p.densidad_seca_kg_m3),r:4,fill:'#167e72'});
 if(v.pico_estimado){const p=v.pico_estimado;mk('circle',{cx:x(p.humedad_pct),cy:y(p.densidad_seca_kg_m3),r:5,fill:'#c77712'});}
 mk('text',{x:330,y:310,'text-anchor':'middle','font-size':12,fill:'currentColor'},'Humedad (%) — densidad seca en kg/m³');$('output').append(svg);
 $('output').append(el('p','small text-secondary','Verde: puntos medidos. Naranja: máximo estimado (si está disponible).'));
}
function renderCbr(v){
 const pts=v.probetas_cbr;
 technicalTable(['Probeta','Golpes','H antes (%)','H fin comp. (%)','H final (%)','D seca antes (kg/m³)','D seca después (kg/m³)','Expansión (%)','CBR 2,54 (%)','CBR 5,08 (%)','CBR elegido (%)'],pts.map(p=>[p.probeta,p.golpes,p.humedad_antes_pct,p.humedad_despues_pct,p.humedad_final_pct,p.densidad_seca_kg_m3,p.densidad_seca_despues_kg_m3,p.expansion_pct,p.cbr_254_pct,p.cbr_508_pct,p.cbr_seleccionado_pct]));
 const chart=(series,xlabel,ylabel,extra=[])=>{
 const colors=['#168579','#805ad5','#bf7512','#3971b7','#b34c63'];const all=series.flatMap(s=>s.data).concat(extra);
 if(!all.length)return;
 const xmin=Math.min(...all.map(p=>p[0])),xmax=Math.max(...all.map(p=>p[0])),ymin=0,ymax=Math.max(1,...all.map(p=>p[1]))*1.1;
 const x=n=>66+539*(n-xmin)/Math.max(xmax-xmin,.001),y=n=>270-240*(n-ymin)/(ymax-ymin);
 const ns='http://www.w3.org/2000/svg',svg=document.createElementNS(ns,'svg');svg.setAttribute('viewBox','0 0 640 320');svg.setAttribute('width','100%');svg.setAttribute('role','img');svg.setAttribute('aria-label',ylabel+' / '+xlabel);
 const mk=(tag,attrs,txt)=>{const node=document.createElementNS(ns,tag);for(const [k,val] of Object.entries(attrs))node.setAttribute(k,String(val));if(txt!==undefined)node.textContent=txt;svg.append(node);};
 mk('text',{x:66,y:16,'font-size':12,fill:'currentColor'},ylabel);
 for(let i=0;i<=5;i++){const a=ymax*i/5,b=xmin+(xmax-xmin)*i/5;mk('line',{x1:66,x2:605,y1:y(a),y2:y(a),stroke:'#aaa','stroke-opacity':'.4'});mk('text',{x:58,y:y(a)+4,'text-anchor':'end','font-size':10,fill:'currentColor'},a.toFixed(1));mk('text',{x:x(b),y:288,'text-anchor':'middle','font-size':10,fill:'currentColor'},b.toFixed(2));}
 series.forEach((s,i)=>{mk('polyline',{points:s.data.map(p=>x(p[0])+','+y(p[1])).join(' '),fill:'none',stroke:colors[i%5],'stroke-width':2});for(const p of s.data)mk('circle',{cx:x(p[0]),cy:y(p[1]),r:3,fill:colors[i%5]});});
 for(const p of extra)mk('circle',{cx:x(p[0]),cy:y(p[1]),r:6,fill:'#222',stroke:'#fff','stroke-width':1});
 mk('text',{x:330,y:310,'text-anchor':'middle','font-size':12,fill:'currentColor'},xlabel);
 $('output').append(svg);
 const legend=el('p','small');series.forEach((s,i)=>{const label=el('span','me-3',s.label);label.style.color=colors[i%5];legend.append(label);});$('output').append(legend);
 };
 chart(pts.map(p=>({label:p.probeta,data:p.curva.map(q=>[q.penetracion_mm-p.origen_mm,q.tension_mpa])})),'Penetración corregida (mm)','Tensión (MPa)');
 const values=pts.filter(p=>p.cbr_seleccionado_pct!==null).map(p=>[p.densidad_seca_kg_m3,p.cbr_seleccionado_pct]);
 chart([{label:'Probetas medidas',data:values}],'Densidad seca antes de inmersión (kg/m³)','CBR (%)',v.resultados.cbr_objetivo===null?[]:[[v.resultados.densidad_objetivo_kg_m3,v.resultados.cbr_objetivo]]);
}
function renderAtterberg(v){
 const points=v.determinaciones;if(!points.length)return;
 const fmt=x=>Number(x).toLocaleString('es-CL',{maximumFractionDigits:3});
 const isLL=points[0].golpes!==undefined;
 const wrap=el('div','table-responsive');const t=el('table','table table-sm');const h=el('tr');
 for(const label of ['Cápsula',...(isLL?['Golpes']:[]),'Agua (g)','Suelo seco (g)','Humedad (%)'])h.append(el('th','',label));const head=el('thead');head.append(h);t.append(head);
 const b=el('tbody');for(const p of points){const row=el('tr');for(const value of [p.capsula,...(isLL?[p.golpes]:[]),p.agua_g,p.suelo_seco_g,p.humedad_redondeada_pct])row.append(el('td','',typeof value==='number'?fmt(value):value));b.append(row);}t.append(b);wrap.append(t);$('output').append(wrap);
 if(v.estado_ip)$('output').append(el('p','text-secondary','Estado IP: '+v.estado_ip.replaceAll('_',' ')));
 if(!isLL||!v.ajuste_fluidez)return;
 const fit=v.ajuste_fluidez,ys=points.map(p=>p.humedad_redondeada_pct);
 const line=n=>fit.intercepto+fit.pendiente*Math.log10(n);
 const min=Math.min(...ys,line(10),line(45)),max=Math.max(...ys,line(10),line(45));
 const margin=Math.max(1,(max-min)*.1),lo=min-margin,hi=max+margin;
 const x=n=>55+550*Math.log(n/10)/Math.log(4.5),y=w=>270-240*(w-lo)/(hi-lo);
 const ns='http://www.w3.org/2000/svg',svg=document.createElementNS(ns,'svg');svg.setAttribute('viewBox','0 0 640 320');svg.setAttribute('width','100%');svg.setAttribute('role','img');svg.setAttribute('aria-label','Curva de fluidez del límite líquido');
 const mk=(tag,attrs,txt)=>{const node=document.createElementNS(ns,tag);for(const [k,v] of Object.entries(attrs))node.setAttribute(k,String(v));if(txt!==undefined)node.textContent=txt;svg.append(node);};
 for(let i=0;i<=5;i++){const w=lo+(hi-lo)*i/5;mk('line',{x1:55,x2:605,y1:y(w),y2:y(w),stroke:'#aaa','stroke-opacity':'.4'});mk('text',{x:48,y:y(w)+4,'text-anchor':'end','font-size':10,fill:'currentColor'},fmt(w)+'%');}
 for(const n of [10,15,20,25,30,35,40,45]){mk('line',{x1:x(n),x2:x(n),y1:30,y2:270,stroke:'#aaa','stroke-opacity':'.4'});mk('text',{x:x(n),y:288,'text-anchor':'middle','font-size':10,fill:'currentColor'},n);}
 mk('line',{x1:x(10),y1:y(line(10)),x2:x(45),y2:y(line(45)),stroke:'#167e72','stroke-width':2});
 mk('line',{x1:x(25),x2:x(25),y1:30,y2:270,stroke:'#777','stroke-dasharray':'5 4'});
 for(const p of points)mk('circle',{cx:x(p.golpes),cy:y(p.humedad_redondeada_pct),r:4,fill:'#167e72'});
 mk('text',{x:330,y:310,'text-anchor':'middle','font-size':12,fill:'currentColor'},'Golpes (escala logarítmica)');
 $('output').append(svg);
}
function renderCurve(points){
 const wrap=el('div','table-responsive');const t=el('table','table table-sm');
 const head=el('thead');const hr=el('tr');for(const x of ['Tamiz (mm)','Masa (g)','Retenido (%)','Pasa (%)','Pasa redondeado (%)'])hr.append(el('th','',x));head.append(hr);t.append(head);
 const b=el('tbody');const fmt=x=>Number(x).toLocaleString('es-CL',{maximumFractionDigits:4});
 for(const p of points){const row=el('tr');for(const n of [p.tamiz_mm,p.retenido_g,p.retenido_pct,p.pasa_pct,p.pasa_redondeado])row.append(el('td','',fmt(n)));b.append(row);}t.append(b);wrap.append(t);$('output').append(wrap);
 const ns='http://www.w3.org/2000/svg',svg=document.createElementNS(ns,'svg');svg.setAttribute('viewBox','0 0 640 320');svg.setAttribute('width','100%');svg.setAttribute('role','img');svg.setAttribute('aria-label','Curva granulométrica; datos disponibles en tabla');
 const mk=(tag,attrs,txt)=>{const node=document.createElementNS(ns,tag);for(const [k,v] of Object.entries(attrs))node.setAttribute(k,String(v));if(txt!==undefined)node.textContent=txt;svg.append(node);};
 const x=v=>55+550*Math.log(v/.08)/Math.log(80/.08),y=v=>270-v*2.4;
 for(let p=0;p<=100;p+=20){mk('line',{x1:55,x2:605,y1:y(p),y2:y(p),stroke:'#aaa','stroke-opacity':'.4'});mk('text',{x:48,y:y(p)+4,'text-anchor':'end','font-size':11,fill:'currentColor'},p+'%');}
 for(const v of [.08,.5,2,5,10,20,50,80]){mk('line',{x1:x(v),x2:x(v),y1:30,y2:270,stroke:'#aaa','stroke-opacity':'.4'});mk('text',{x:x(v),y:288,'text-anchor':'middle','font-size':10,fill:'currentColor'},fmt(v));}
 mk('polyline',{points:points.map(p=>x(p.tamiz_mm)+','+y(p.pasa_redondeado)).join(' '),fill:'none',stroke:'#167e72','stroke-width':2.5});
 for(const p of points)mk('circle',{cx:x(p.tamiz_mm),cy:y(p.pasa_redondeado),r:3,fill:'#167e72'});
 mk('text',{x:330,y:310,'text-anchor':'middle','font-size':12,fill:'currentColor'},'Abertura (mm), escala logarítmica');
 $('output').append(svg);
}
function lock(on){busy=on;$('calculate').disabled=on||saved;$('save').disabled=on||saved;$('reset').disabled=on;}
function frozen(on){for(const i of $('capture').querySelectorAll('input,select,button'))if(!['reset','save','calculate'].includes(i.id))i.disabled=on;if(!on)syncTables();}
$('capture').addEventListener('input',()=>{if(!saved&&!uuid)syncTables();invalidate();});
$('definition').onchange=render;
$('capture').onsubmit=async e=>{e.preventDefault();if(busy||saved)return;lock(true);try{show(await api('/ensayos-tecnicos/calcular',input()));notice('Cálculo preliminar completado.');}catch(e){notice(e.message);}finally{lock(false);}};
$('save').onclick=async()=>{if(busy||saved||!$('capture').reportValidity())return;
 if(!$('sample').value||!$('date').value){notice('Indica ID de muestra ficticia y fecha.');return;}
 lock(true);try{
  // Congelar el contenido tras el primer intento. Reintentos conservan UUID y datos.
  uuid=uuid||crypto.randomUUID();frozen(true);
  const v=await api('/ensayos-tecnicos/guardar',{...input(),muestra_id:$('sample').value,fecha:$('date').value,client_uuid:uuid});
  saved=true;notice('Borrador '+v.id+' guardado'+(v.repetido?' (reintento sin duplicado)':'')+'.');
 }catch(e){notice(e.message+' — reintenta con los mismos datos o inicia un nuevo registro si comprobaste que no se guardó.');}finally{lock(false);}
};
$('reset').onclick=()=>{if(uuid&&!saved&&!confirm('Si el intento anterior se guardó, iniciar otro registro puede duplicarlo. ¿Continuar?'))return;uuid=null;saved=false;frozen(false);render();lock(false);notice('Nuevo registro.');};
let classSample=null;
$('classSample').oninput=()=>{classSample=null;$('classChoices').replaceChildren();$('classRun').disabled=true;$('classOutput').replaceChildren();};
$('classLoad').onclick=async()=>{const sample=$('classSample').value;classSample=null;$('classRun').disabled=true;$('classChoices').replaceChildren();$('classOutput').replaceChildren();
 try{const v=await api('/ensayos-tecnicos/clasificar',{muestra_id:sample});if(sample!==$('classSample').value)return;classSample=sample;
 for(const [code,name] of [['S01','Granulometría'],['S03','Límite líquido'],['S04','Límite plástico']]){
  const label=el('label','form-label d-block',name);const sel=el('select','form-select mb-2');sel.dataset.code=code;
  const initial=el('option','','Seleccionar resultado');initial.value='';sel.append(initial);
  for(const r of v.candidatos.filter(x=>x.ensayo_codigo===code)){const o=el('option','','Resultado '+r.id+' · versión '+r.version+' · '+r.fecha);o.value=r.id;sel.append(o);}label.append(sel);$('classChoices').append(label);
 }$('classRun').disabled=false;
 }catch(e){$('classOutput').textContent=e.message;}
};
$('classRun').onclick=async()=>{if(classSample!==$('classSample').value||!classSample)return;const ids=Object.fromEntries([...$('classChoices').querySelectorAll('select')].map(s=>[s.dataset.code,s.value]));
 try{const v=await api('/ensayos-tecnicos/clasificar',{muestra_id:classSample,resultados:ids,mineral_confirmado:$('classMineral').checked});
 $('classOutput').replaceChildren(el('h3','','Estimación preliminar'),el('p','','USCS: '+(v.uscs??'Pendiente')),el('p','','AASHTO: '+(v.aashto??'Pendiente')+(v.indice_grupo===null?'':' ('+v.indice_grupo+')')),el('p','','IP: '+v.ip+' puntos; finos: '+v.finos_pct+' %'));
 for(const w of v.avisos)$('classOutput').append(el('p','alert alert-warning',w));
 $('classOutput').append(el('p','small text-secondary',v.perfil+' — fuentes: '+Object.entries(v.fuentes).map(([k,r])=>k+' #'+r.resultado_id+' v'+r.version).join(', ')));
 }catch(e){$('classOutput').textContent=e.message;}
};
let drSample=null;
$('drSample').oninput=()=>{drSample=null;$('drChoices').replaceChildren();$('drRun').disabled=true;$('drOutput').replaceChildren();};
$('drLoad').onclick=async()=>{const sample=$('drSample').value;drSample=null;$('drRun').disabled=true;$('drChoices').replaceChildren();$('drOutput').replaceChildren();
 try{const v=await api('/ensayos-tecnicos/densidad-relativa',{muestra_id:sample});if(sample!==$('drSample').value)return;drSample=sample;
 for(const [code,name] of [['S11','Densidad mínima'],['S12','Densidad máxima vibrada']]){
 const l=el('label','form-label d-block',name);const s=el('select','form-select mb-2');s.dataset.code=code;const o=el('option','','Seleccionar resultado');o.value='';s.append(o);
 for(const r of v.candidatos.filter(x=>x.ensayo_codigo===code)){const a=el('option','','Resultado '+r.id+' · versión '+r.version);a.value=r.id;s.append(a);}l.append(s);$('drChoices').append(l);}
 $('drRun').disabled=false;
 }catch(e){$('drOutput').textContent=e.message;}
};
$('drRun').onclick=async()=>{if(!drSample||drSample!==$('drSample').value)return;const ids=Object.fromEntries([...$('drChoices').querySelectorAll('select')].map(s=>[s.dataset.code,s.value]));
 try{const v=await api('/ensayos-tecnicos/densidad-relativa',{muestra_id:drSample,resultados:ids,densidad_terreno_kg_m3:$('drField').value.replace(',','.'),origen:$('drOrigin').value});
 $('drOutput').replaceChildren(el('h3','','Densidad relativa: '+v.densidad_relativa_pct.toLocaleString('es-CL',{maximumFractionDigits:2})+' %'),el('p','','Mínima '+v.densidad_minima_kg_m3+' · máxima '+v.densidad_maxima_kg_m3+' · terreno '+v.densidad_terreno_kg_m3+' kg/m³'));
 for(const w of v.avisos)$('drOutput').append(el('p','alert alert-warning',w));
 $('drOutput').append(el('p','small text-secondary',Object.entries(v.fuentes).map(([k,r])=>k+' #'+r.resultado_id+' v'+r.version).join(', ')));
 }catch(e){$('drOutput').textContent=e.message;}
};

let fieldSchema=null,fieldEnabled=false,fieldUuids=[],fieldBusy=false,fieldFrozen=false,fieldSaved=false;
function fstatus(s){$('fieldStatus').textContent=s;}
function fmake(specs,root){for(const spec of specs){const col=el('div','col-6 col-md-4');col.append(field(spec));root.append(col);}}
function fieldBuild(){
 if(fieldFrozen||fieldBusy)return;
 const n=Number($('fieldCount').value);if(!Number.isInteger(n)||n<1||n>60){fstatus('Cantidad entre 1 y 60');return;}
 const root=$('fieldRows');
 if(n<root.children.length&&!confirm('Se quitarán los últimos controles y sus datos. ¿Continuar?')){$('fieldCount').value=root.children.length;return;}
 while(root.children.length>n)root.lastElementChild.remove();
 while(root.children.length<n){
  const i=root.children.length;
  const section=el('details','border rounded p-3 mb-2');section.open=i===0;section.append(el('summary','fw-bold','Control '+(i+1)));
  const point=el('div','row g-2 mt-2');point.dataset.group='punto';fmake(fieldSchema.punto,point);
  const m=el('div','row g-2 mt-2');m.dataset.group='mediciones';fmake(fieldSchema[$('fieldMethod').value],m);section.append(point,m);root.append(section);
 }fieldReferenceUI();$('fieldOutput').replaceChildren();
}
function fieldInit(schema,enabled){
 fieldSchema=schema;fieldEnabled=enabled;fmake(schema.comunes,$('fieldCommon'));
 const date=$('fieldCommon').querySelector('[data-field="fecha"]');date.type='date';date.value=$('date').value;
 $('fieldCommon').querySelector('[data-field="referencia"]').value='sin_referencia';
 $('fieldSave').hidden=!enabled;$('fieldList').hidden=!enabled;$('fieldWorkspace').hidden=false;fieldBuild();
}

function fieldReferenceUI(){
 const root=$('fieldCommon'),type=root.querySelector('[data-field="referencia"]')?.value;
 if(!type)return;
 const revised=['proctor_revisado','relativa_revisada','proctor_externo','relativa_externa'].includes(type);
 $('fieldRefPicker').hidden=!revised||!fieldEnabled;
 for(const key of ['referencia_revisada_id','aplicabilidad','proctor_id','dmin_id','dmax_id']){
    const visible=key==='referencia_revisada_id'||key==='aplicabilidad'?revised:key==='proctor_id'?type==='proctor':type==='relativa';
    for(const e of $('fieldForm').querySelectorAll('[data-field="'+key+'"]')){
      e.closest('label').hidden=!visible;if(!visible&&!fieldFrozen)e.value='';
      if(key==='referencia_revisada_id')e.setAttribute('list','fieldRefOptions');
    }
 }
}
function clearFieldReferences(){
 $('fieldRefOptions').replaceChildren();$('fieldRefSummary').replaceChildren();
 for(const e of $('fieldForm').querySelectorAll('[data-field="referencia_revisada_id"]'))e.value='';
}
$('fieldFindRefs').onclick=async()=>{
 if(fieldBusy||fieldFrozen)return;
 const root=$('fieldCommon'),get=k=>root.querySelector('[data-field="'+k+'"]').value;
 const ot=get('ot_id'),mat=get('material_id'),type=get('referencia');
 if(!ot||!mat){fstatus('Indica OT y material antes de buscar.');return;}
 fieldLock(true);
 try{
 const v=await api('/ensayos-tecnicos/terreno',{accion:'referencias',ot_id:ot,material_id:mat,metodo_referencia:type.startsWith('proctor')?'proctor':'relativa',origen:type.endsWith('_externo')?'externo':'propio'});
 if(get('ot_id')!==ot||get('material_id')!==mat||get('referencia')!==type)return;
 const list=$('fieldRefOptions'),summary=$('fieldRefSummary');list.replaceChildren();summary.replaceChildren();
 for(const r of v.referencias){const desc=Object.entries(r.valores).map(([k,x])=>k+' '+x).join(' / ')+(r.origen==='externo'?' · '+r.documento.laboratorio+' / '+r.documento.informe+' v'+r.documento.version_documento:' · fuentes '+r.fuentes.map(s=>'#'+s.resultado_id+' v'+s.version).join(', '));
 const o=el('option');o.value=String(r.id);o.label=desc;list.append(o);
 const line=el('div','d-flex gap-2 align-items-center mb-1');line.append(el('span','', '#'+r.id+' · '+desc));const b=el('button','btn btn-sm btn-outline-primary','Usar común');b.type='button';b.onclick=()=>{if(fieldFrozen||fieldBusy)return;root.querySelector('[data-field="referencia_revisada_id"]').value=String(r.id);$('fieldOutput').replaceChildren();fstatus('Referencia común #'+r.id+' seleccionada.');};line.append(b);summary.append(line);}
 fstatus(v.referencias.length+' referencias revisadas disponibles; '+v.excluidas+' excluidas. Máximo '+v.limite+'.');
 }catch(e){fstatus(e.message);}finally{fieldLock(false);}
};

function fieldInput(){
 return {metodo:$('fieldMethod').value,comunes:read($('fieldCommon')),controles:[...$('fieldRows').children].map((r,i)=>({punto:read(r.querySelector('[data-group="punto"]')),mediciones:read(r.querySelector('[data-group="mediciones"]')),client_uuid:fieldUuids[i]}))};
}
function fieldShow(v){
 const output=$('fieldOutput');output.replaceChildren(el('h3','',v.guardado?'Controles guardados':'Resultados preliminares / recuperados'));
 const wrap=el('div','table-responsive');const table=el('table','table table-sm');const head=el('thead');const h=el('tr');for(const x of ['Control','Ubicación','Estructura','Capa','Material','Procedencia','H (%)','D. húmeda (kg/m³)','D. seca (kg/m³)','Compactación (%)','DR (%)','Referencia revisada','Registro'])h.append(el('th','',x));head.append(h);table.append(head);const b=el('tbody');
 for(const r of v.controles){const p=r.contexto.punto,d=r.resultados,tr=el('tr');for(const x of [p.codigo,p.ubicacion,p.estructura,p.capa,r.contexto.material?.nombre,r.contexto.material?.procedencia,d.humedad_pct,d.dch_kg_m3,d.dcs_kg_m3,d.compactacion_pct,d.densidad_relativa_pct,r.referencia_revisada?(r.referencia_revisada.origen==='externo'?'Externa ':'Propia ')+r.referencia_revisada.id:null,r.id])tr.append(el('td','',x==null?'—':typeof x==='number'?x.toLocaleString('es-CL',{maximumFractionDigits:3}):String(x)));b.append(tr);
 for(const msg of r.avisos||[])output.append(el('p','small text-secondary',p.codigo+': '+msg));}table.append(b);wrap.append(table);output.prepend(wrap);
}
function fieldLock(on){fieldBusy=on;for(const e of $('fieldForm').querySelectorAll('input,select,button'))if(e.id!=='fieldNew')e.disabled=on||fieldFrozen&&!['fieldSave','fieldList'].includes(e.id);$('fieldNew').disabled=on;$('fieldSave').disabled=on||fieldSaved;}
async function fieldRun(write){
 if(fieldBusy||fieldSaved||(!write&&fieldFrozen))return;
 if(Number($('fieldCount').value)!==$('fieldRows').children.length){fstatus('Pulsa Crear / ajustar controles antes de calcular o guardar.');return;}
 if(!fieldFrozen){const invalid=$('fieldForm').querySelector('input:invalid,select:invalid');if(invalid){const details=invalid.closest('details');if(details)details.open=true;}if(!$('fieldForm').reportValidity())return;}
 if(write&&!confirm('Guardar todos los controles como borradores ficticios de prueba. ¿Continuar?'))return;
 if(write){if(!fieldUuids.length)fieldUuids=[...$('fieldRows').children].map(()=>crypto.randomUUID());fieldFrozen=true;}
 fieldLock(true);try{const v=await api('/ensayos-tecnicos/terreno',{...fieldInput(),accion:write?'guardar':'calcular'});fieldShow(v);if(write)fieldSaved=true;fstatus(write?'Lote guardado.':'Cálculo preliminar completado.');}catch(e){fstatus(e.message+(write?' — reintenta los mismos datos o inicia un lote nuevo tras verificar la OT.':''));}finally{fieldLock(false);}
}
$('fieldBuild').onclick=fieldBuild;
let lastFieldMethod='S14';
$('fieldMethod').onchange=()=>{if(fieldFrozen||fieldBusy)return;if(!confirm('Cambiar método reinicia las mediciones individuales. ¿Continuar?')){$('fieldMethod').value=lastFieldMethod;return;}lastFieldMethod=$('fieldMethod').value;$('fieldRows').replaceChildren();fieldBuild();};
$('fieldForm').onsubmit=e=>{e.preventDefault();fieldRun(false);};
$('fieldSave').onclick=()=>fieldRun(true);
$('fieldNew').onclick=()=>{if(fieldBusy)return;if(!confirm('Reiniciar lote. Si hubo un intento de guardado, verifica la OT antes de duplicar registros. ¿Continuar?'))return;fieldFrozen=false;fieldSaved=false;fieldUuids=[];$('fieldRows').replaceChildren();fieldLock(false);fieldBuild();fstatus('Nuevo lote; antecedentes comunes conservados.');};
$('fieldList').onclick=async()=>{if(fieldBusy)return;const ot=$('fieldCommon').querySelector('[data-field="ot_id"]').value;fieldLock(true);try{fieldShow(await api('/ensayos-tecnicos/terreno',{accion:'listar',ot_id:ot}));fstatus('Controles de la OT recuperados.');}catch(e){fstatus(e.message);}finally{fieldLock(false);}};
$('fieldForm').addEventListener('input',e=>{if(!fieldFrozen){$('fieldOutput').replaceChildren();if(e.target.closest('#fieldCommon')&&['ot_id','material_id','referencia'].includes(e.target.dataset.field)){clearFieldReferences();fieldReferenceUI();}}});


let expSchema=null,expUUID=null,expBusy=false,expSaved=false;
const expStatus=t=>$('explorationStatus').textContent=t;
function expClear(){if(!expUUID)$('explorationOutput').replaceChildren();}
function expRender(){
 $('explorationFields').replaceChildren();$('explorationTables').replaceChildren();fmake(expSchema.campos,$('explorationFields'));
 const date=$('explorationFields').querySelector('[data-field="fecha"]');date.type='date';date.value=$('date').value;
 for(const t of expSchema.tablas)$('explorationTables').append(table(t,expClear));
 const first=$('explorationTables').querySelector('[data-table="estratos"] [data-field="desde_m"]');first.value='0';
 const waterDate=$('explorationTables').querySelector('[data-table="napa"] [data-field="fecha"]');waterDate.value=date.value;
 $('explorationOutput').replaceChildren();
}
function expInit(schema,enabled){expSchema=schema;expRender();$('explorationSave').hidden=!enabled;$('explorationList').hidden=!enabled;$('explorationWorkspace').hidden=false;}
function expInput(){return {campos:read($('explorationFields')),tablas:Object.fromEntries([...$('explorationTables').querySelectorAll('[data-table]')].map(t=>[t.dataset.table,[...t.querySelectorAll('[data-row]')].map(read)]))};}
function expProfile(v,root){
 const c=v.mediciones.campos,t=v.mediciones.tablas;root.append(el('h3','',c.codigo+' — '+c.ubicacion+' ('+c.profundidad_m+' m)'+(v.id?' · registro '+v.id:'')));
 const ns='http://www.w3.org/2000/svg',svg=document.createElementNS(ns,'svg');const h=Math.max(260,v.perfil.length*65+40);
 svg.setAttribute('viewBox','0 0 560 '+h);svg.setAttribute('width','100%');svg.setAttribute('role','img');svg.setAttribute('aria-label','Perfil estratigráfico esquemático; profundidades y muestras en tabla');
 const mk=(tag,attrs,txt)=>{const e=document.createElementNS(ns,tag);for(const [k,val] of Object.entries(attrs))e.setAttribute(k,String(val));if(txt!==undefined)e.textContent=txt;svg.append(e);};
 const y=z=>20+(h-40)*z/c.profundidad_m;const colors=['#ae855e','#d6c09a','#a6a49c','#b2a59c','#d2b7a4'];
 v.perfil.forEach((r,i)=>{mk('rect',{x:65,y:y(r.desde_m),width:115,height:y(r.hasta_m)-y(r.desde_m),fill:colors[i%colors.length],stroke:'#555','stroke-width':.7});mk('text',{x:122,y:(y(r.desde_m)+y(r.hasta_m))/2+4,'text-anchor':'middle','font-size':11,fill:'#222'},r.codigo);mk('line',{x1:55,x2:180,y1:y(r.desde_m),y2:y(r.desde_m),stroke:'currentColor',opacity:.6});mk('text',{x:50,y:y(r.desde_m)+4,'text-anchor':'end','font-size':11,fill:'currentColor'},r.desde_m+' m');});
 mk('text',{x:50,y:y(c.profundidad_m)+4,'text-anchor':'end','font-size':11,fill:'currentColor'},c.profundidad_m+' m');
 for(const m of t.muestras){const z=(m.desde_m+m.hasta_m)/2;mk('line',{x1:180,x2:203,y1:y(z),y2:y(z),stroke:'currentColor'});mk('text',{x:208,y:y(z)+4,'font-size':11,fill:'currentColor'},m.codigo);}
 for(const w of t.napa.filter(r=>r.estado==='observada')){mk('line',{x1:65,x2:180,y1:y(w.profundidad_m),y2:y(w.profundidad_m),stroke:'#166bb2','stroke-width':2,'stroke-dasharray':'5 3'});}
 root.append(svg,el('p','small text-secondary','Colores esquemáticos, no simbología normativa. Líneas azules: niveles de napa observados; ver fechas abajo.'));
 const tab=(headers,rows)=>{const wrap=el('div','table-responsive'),table=el('table','table table-sm'),head=el('thead'),hr=el('tr');headers.forEach(x=>hr.append(el('th','',x)));head.append(hr);table.append(head);const b=el('tbody');for(const row of rows){const tr=el('tr');row.forEach(x=>tr.append(el('td','',String(x??'—'))));b.append(tr);}table.append(b);wrap.append(table);root.append(wrap);};
 tab(['Estrato','Desde (m)','Hasta (m)','Espesor (m)','Descripción','Color','Humedad'],v.perfil.map(r=>[r.codigo,r.desde_m,r.hasta_m,Number(r.espesor_m.toFixed(4)),r.descripcion,r.color,r.humedad]));
 tab(['Muestra','Estrato','Desde (m)','Hasta (m)','ID laboratorio'],t.muestras.map(m=>[m.codigo,m.estrato,m.desde_m,m.hasta_m,m.muestra_id]));
 tab(['Fecha','Hora','Napa','Profundidad (m)','Observaciones'],t.napa.map(w=>[w.fecha,w.hora,w.estado,w.profundidad_m,w.observaciones]));
 for(const a of v.avisos||[])root.append(el('p','small text-secondary',a));
}
function expLock(on){expBusy=on;for(const e of $('explorationForm').querySelectorAll('input,select,button'))e.disabled=on||!!expUUID&&!['explorationNew','explorationList','explorationSave'].includes(e.id);$('explorationSave').disabled=on||expSaved;}
async function expRun(write){
 if(expBusy||expSaved||(!write&&expUUID))return;
 if(!expUUID&&!$('explorationForm').reportValidity())return;
 if(write&&!confirm('Guardar como borrador ficticio de prueba. ¿Continuar?'))return;
 if(write)expUUID=expUUID||crypto.randomUUID();
 expLock(true);try{const v=await api('/ensayos-tecnicos/exploracion',{accion:write?'guardar':'previsualizar',entrada:expInput(),client_uuid:expUUID});
 if(write){expSaved=true;expStatus('Calicata '+v.id+' guardada. Recuperar por OT para ver el registro.');}
 else{$('explorationOutput').replaceChildren();expProfile(v,$('explorationOutput'));expStatus('Perfil preliminar listo.');}
 }catch(e){expStatus(e.message+(write?' — conserva los datos para reintentar o verifica la OT antes de comenzar otro registro.':''));}finally{expLock(false);}
}
$('explorationForm').onsubmit=e=>{e.preventDefault();expRun(false);};
$('explorationForm').addEventListener('input',expClear);
$('explorationSave').onclick=()=>expRun(true);
$('explorationNew').onclick=()=>{if(expBusy||!confirm('Reiniciar calicata. Si hubo un intento de guardado, verifica la OT antes de duplicarla. ¿Continuar?'))return;expUUID=null;expSaved=false;expRender();expLock(false);expStatus('Nueva calicata.');};
$('explorationList').onclick=async()=>{if(expBusy)return;const ot=$('explorationFields').querySelector('[data-field="ot_id"]').value;expLock(true);try{const v=await api('/ensayos-tecnicos/exploracion',{accion:'listar',ot_id:ot});const root=$('explorationOutput');root.replaceChildren();for(const r of v.exploraciones)expProfile(r,root);expStatus(v.exploraciones.length+' calicatas recuperadas.');}catch(e){expStatus(e.message);}finally{expLock(false);}};


let waterSchema=null,waterUUID=null,waterBusy=false,waterSaved=false,waterMethod='S17';
const waterStatus=t=>$('waterStatus').textContent=t;
function waterClear(){if(!waterUUID)$('waterOutput').replaceChildren();}
function waterRender(){
 $('waterFields').replaceChildren();$('waterTables').replaceChildren();
 fmake(waterSchema[waterMethod].campos,$('waterFields'));
 const date=$('waterFields').querySelector('[data-field="fecha"]');date.type='date';date.value=$('date').value;
 for(const t of waterSchema[waterMethod].tablas)$('waterTables').append(table(t,waterClear));waterClear();
}
function waterInit(schema,enabled){waterSchema=schema;waterRender();$('waterSave').hidden=!enabled;$('waterList').hidden=!enabled;$('waterWorkspace').hidden=false;}
function waterInput(){return {campos:read($('waterFields')),tablas:Object.fromEntries([...$('waterTables').querySelectorAll('[data-table]')].map(t=>[t.dataset.table,[...t.querySelectorAll('[data-row]')].map(read)]))};}
function waterShow(v,root){
 root.append(el('h3','',v.contexto.punto.codigo+(v.id?' — registro '+v.id:'')));
 for(const [k,x] of Object.entries(v.resultados))root.append(el('p','mb-1',k.replaceAll('_',' ')+': '+(x==null?'No determinado':Number(x).toLocaleString('es-CL',{maximumFractionDigits:4}))));
 const table=el('table','table table-sm'),head=el('thead'),tr=el('tr');const keys=Object.keys(v.serie[0]||{});keys.forEach(k=>tr.append(el('th','',k.replaceAll('_',' '))));head.append(tr);table.append(head);
 const b=el('tbody');for(const r of v.serie){const row=el('tr');keys.forEach(k=>row.append(el('td','',r[k]==null?'—':typeof r[k]==='number'?r[k].toLocaleString('es-CL',{maximumFractionDigits:4}):String(r[k]))));b.append(row);}table.append(b);const wrap=el('div','table-responsive');wrap.append(table);root.append(wrap);
 for(const w of v.avisos)root.append(el('p','small text-secondary',w));
 if((v.definicion_id.startsWith('S17')||v.definicion_id.startsWith('S18'))&&v.serie.length>1){
 const plot=(key,label,xkey='tiempo_s',xlabel='Tiempo (s)')=>{const data=v.serie.filter(r=>r[key]!=null);if(!data.length)return;
 const ns='http://www.w3.org/2000/svg',svg=document.createElementNS(ns,'svg');svg.setAttribute('viewBox','0 0 520 200');svg.setAttribute('width','100%');svg.setAttribute('role','img');svg.setAttribute('aria-label',label+' versus '+xlabel);
 const ymax=Math.max(1,...data.map(r=>r[key])),xmax=Math.max(1,...data.map(r=>r[xkey]));const x=n=>45+460*n/xmax,y=n=>165-140*n/ymax;
 const node=(tag,attrs,t)=>{const e=document.createElementNS(ns,tag);for(const [k,v] of Object.entries(attrs))e.setAttribute(k,String(v));if(t!==undefined)e.textContent=t;svg.append(e);};
 node('text',{x:45,y:13,fill:'currentColor','font-size':11},label);
 for(let i=0;i<=4;i++){const val=ymax*i/4;node('line',{x1:45,x2:505,y1:y(val),y2:y(val),stroke:'#999',opacity:.4});node('text',{x:39,y:y(val)+4,'text-anchor':'end',fill:'currentColor','font-size':10},val.toFixed(1));}
 node('polyline',{points:data.map(r=>x(r[xkey])+','+y(r[key])).join(' '),fill:'none',stroke:'#168579','stroke-width':2});data.forEach(r=>node('circle',{cx:x(r[xkey]),cy:y(r[key]),r:3,fill:'#168579'}));node('text',{x:275,y:190,'text-anchor':'middle',fill:'currentColor','font-size':11},xlabel+': 0–'+xmax);root.append(svg);};
 if(v.definicion_id.startsWith('S17')){plot('altura_mm','Altura de agua (mm)');plot('kfs_mm_h','Kfs por intervalo (mm/h)');}else{plot('penetracion_mm','Penetración acumulada (mm)','golpes','Golpes acumulados');plot('indice_mm_golpe','Índice (mm/golpe)','penetracion_mm','Penetración (mm)');}
 }
}
function waterLock(on){waterBusy=on;for(const e of $('waterForm').querySelectorAll('input,select,button'))e.disabled=on||!!waterUUID&&!['waterNew','waterList','waterSave'].includes(e.id);$('waterSave').disabled=on||waterSaved;}
async function waterRun(write){
 if(waterBusy||waterSaved||(!write&&waterUUID))return;
 if(!waterUUID&&!$('waterForm').reportValidity())return;
 if(write&&!confirm('Guardar ensayo ficticio de prueba. ¿Continuar?'))return;
 if(write)waterUUID=waterUUID||crypto.randomUUID();
 waterLock(true);try{const v=await api('/ensayos-tecnicos/hidraulica',{accion:write?'guardar':'calcular',metodo:waterMethod,entrada:waterInput(),client_uuid:waterUUID});const root=$('waterOutput');root.replaceChildren();if(write){waterSaved=true;v.controles.forEach(r=>waterShow(r,root));}else waterShow(v,root);waterStatus(write?'Guardado.':'Cálculo preliminar listo.');}catch(e){waterStatus(e.message);}finally{waterLock(false);}
}
$('waterMethod').onchange=()=>{if(waterBusy||waterUUID)return;if(!confirm('Cambiar método reinicia la ficha. ¿Continuar?')){$('waterMethod').value=waterMethod;return;}waterMethod=$('waterMethod').value;waterRender();};
$('waterForm').onsubmit=e=>{e.preventDefault();waterRun(false);};$('waterForm').addEventListener('input',waterClear);
$('waterSave').onclick=()=>waterRun(true);
$('waterNew').onclick=()=>{if(waterBusy||!confirm('Reiniciar ficha; comprueba la OT si hubo intento de guardado. ¿Continuar?'))return;waterUUID=null;waterSaved=false;waterRender();waterLock(false);};
$('waterList').onclick=async()=>{if(waterBusy)return;waterLock(true);try{const v=await api('/ensayos-tecnicos/hidraulica',{accion:'listar',ot_id:$('waterFields').querySelector('[data-field="ot_id"]').value});const root=$('waterOutput');root.replaceChildren();v.controles.forEach(r=>waterShow(r,root));waterStatus(v.controles.length+' controles recuperados.');}catch(e){waterStatus(e.message);}finally{waterLock(false);}};


let reviewRecord=null,reviewBusy=false;
const reviewStatus=t=>$('reviewStatus').textContent=t;
const reviewReset=()=>{reviewRecord=null;$('reviewDetail').replaceChildren();$('reviewCorrection').hidden=true;$('fieldRefCorrection').hidden=true;for(const id of ['reviewSubmit','reviewReturn','reviewApprove','reviewReopen'])$(id).disabled=true;};
function reviewLock(on){reviewBusy=on;for(const id of ['reviewLoad','reviewRefCreate','reviewRefLoad','reviewCorrect'])$(id).disabled=on;reviewButtons();}
function reviewButtons(){const state=reviewRecord?.revision,eligible=reviewRecord?.registro.estado==='borrador',own=Number(reviewRecord?.registro.autor)===technicalUserId,code=reviewRecord?.tipo==='exploracion'?'S16':reviewRecord?.registro.ensayo_codigo;$('reviewSubmit').disabled=reviewBusy||!eligible||state!=='borrador'||!own;$('reviewReturn').disabled=reviewBusy||!eligible||state!=='solicitado'||own||!myCompetence.has(code);$('reviewApprove').disabled=$('reviewReturn').disabled||reviewRecord?.dependencias?.estado!=='vigente';$('reviewReopen').disabled=reviewBusy||!eligible||state!=='aprobado_piloto'||own||!myCompetence.has(code);}
function reviewFill(root,values){for(const e of root.querySelectorAll('[data-field]')){const v=values[e.dataset.field];if(v!==null&&v!==undefined)e.value=String(v);}}
function reviewShow(v){
 reviewRecord=v;const root=$('reviewDetail');root.replaceChildren(el('h3','',v.tipo+' #'+v.registro.id+' · versión '+v.registro.version+' · '+v.revision));
 const detail=el('details','mb-2');detail.append(el('summary','','Mediciones y resultados originales'));const pre=el('pre','small');pre.textContent=JSON.stringify(v.contenido,null,2);detail.append(pre);root.append(detail);
 for(const e of v.historial)root.append(el('p','small',e.creado_el+' · usuario '+e.actor_id+' · '+e.accion+' — '+e.detalle.nota));
 root.append(el('p','small','Dependencias: '+v.dependencias.estado+' — '+v.dependencias.motivo));
 $('reviewCorrection').hidden=true;$('fieldRefCorrection').hidden=!(Number(v.registro.autor)===technicalUserId&&v.revision==='devuelto'&&v.registro.estado==='borrador'&&['S14','S15'].includes(v.registro.ensayo_codigo));
 const d=defs.find(d=>d.id===v.contenido.definicion_id);
 if(Number(v.registro.autor)===technicalUserId&&v.tipo==='resultado'&&v.revision==='devuelto'&&v.registro.estado==='borrador'&&d&&['S01','S02','S03','S04','S09','S10','S11','S12'].includes(d.ensayo_codigo)){
  $('reviewFields').replaceChildren();$('reviewTables').replaceChildren();for(const fieldDef of d.campos)$('reviewFields').append(field(fieldDef));reviewFill($('reviewFields'),v.contenido.mediciones.campos);
  for(const t of d.tablas){const original=v.contenido.mediciones.tablas[t.key];const section=table({...t,min_rows:original.length,max_rows:original.length},()=>{});$('reviewTables').append(section);[...section.querySelectorAll('[data-row]')].forEach((row,i)=>reviewFill(row,original[i]));}
  $('reviewCorrection').hidden=false;
 }
 reviewButtons();
}
async function reviewLoad(){const kind=$('reviewKind').value,id=$('reviewId').value;reviewReset();reviewLock(true);try{const v=await api('/ensayos-tecnicos/revision',{accion:'ver',tipo:kind,id});if(kind===$('reviewKind').value&&id===$('reviewId').value){reviewShow(v);reviewStatus('Registro recuperado.');}}catch(e){reviewStatus(e.message);}finally{reviewLock(false);}}
async function reviewRun(action){
 if(reviewBusy||!reviewRecord)return;const v=reviewRecord;const note=$('reviewNote').value.trim();if(!note){reviewStatus('Indica motivo o evidencia.');return;}
 if(!confirm('Registrar '+action+' en el historial piloto. ¿Continuar?'))return;
 const body={accion:action,tipo:v.tipo,id:v.registro.id,hash:v.hash,nota:note,confirmado:$('reviewConfirm').checked};
 if(action==='corregir')body.entrada={campos:read($('reviewFields')),tablas:Object.fromEntries([...$('reviewTables').querySelectorAll('[data-table]')].map(t=>[t.dataset.table,[...t.querySelectorAll('[data-row]')].map(read)]))};
 reviewLock(true);try{const r=await api('/ensayos-tecnicos/revision',body);if(action==='corregir')$('reviewId').value=r.id;$('reviewNote').value='';$('reviewConfirm').checked=false;await reviewLoad();}catch(e){reviewStatus(e.message);}finally{reviewLock(false);}
}
$('reviewLoad').onclick=reviewLoad;$('reviewKind').onchange=reviewReset;$('reviewId').oninput=reviewReset;
$('reviewSubmit').onclick=()=>reviewRun('solicitado');$('reviewReturn').onclick=()=>reviewRun('devuelto');$('reviewApprove').onclick=()=>reviewRun('aprobado_piloto');$('reviewReopen').onclick=()=>reviewRun('reabrir');$('reviewCorrect').onclick=()=>reviewRun('corregir');
$('reviewRefCreate').onclick=async()=>{if(reviewBusy)return;reviewLock(true);try{const method=$('reviewRefMethod').value;const r=await api('/ensayos-tecnicos/revision',{accion:'crear_referencia',metodo:method,resultado_1:$('reviewRefFirst').value,resultado_2:method==='relativa'?$('reviewRefSecond').value:null,nota:$('reviewNote').value});$('reviewRefId').value=r.id;reviewStatus('Referencia piloto '+r.id+' registrada.');}catch(e){reviewStatus(e.message);}finally{reviewLock(false);}};
$('reviewRefLoad').onclick=async()=>{if(reviewBusy)return;reviewLock(true);try{const r=await api('/ensayos-tecnicos/revision',{accion:'ver_referencia',id:$('reviewRefId').value});$('reviewRefOutput').replaceChildren(el('pre','small',JSON.stringify(r,null,2)));reviewStatus('Referencia recuperada.');}catch(e){reviewStatus(e.message);}finally{reviewLock(false);}};


let externalRecord=null,externalBusy=false;
const externalStatus=t=>$('externalStatus').textContent=t;
function externalFieldsMode(){
 const root=$('externalFields'),method=root.querySelector('[data-field="metodo"]').value;
 for(const key of ['energia','dmcs','ho_pct','dmin','dmax']){
 const e=root.querySelector('[data-field="'+key+'"]'),show=['energia','dmcs','ho_pct'].includes(key)?method==='proctor':method==='relativa';
 e.closest('label').hidden=!show;if(!show)e.value='';
 }
}
function externalButtons(){const pending=externalRecord?.estado==='pendiente'&&Number(externalRecord?.creado_por)!==technicalUserId&&myCompetence.has(externalRecord?.metodo==='proctor'?'EXT_PROCTOR':'EXT_RELATIVA');$('externalApprove').disabled=externalBusy||!pending;$('externalReject').disabled=externalBusy||!pending;for(const id of ['externalCreate','externalLoad'])$(id).disabled=externalBusy;}
function externalInit(schema){fmake(schema,$('externalFields'));$('externalFields').querySelector('[data-field="fecha_informe"]').type='date';$('externalFields').querySelector('[data-field="metodo"]').onchange=externalFieldsMode;externalFieldsMode();$('externalWorkspace').hidden=false;}
function externalShow(v){externalRecord=v;const root=$('externalDetail');root.replaceChildren(el('h3','mt-3','Externa #'+v.id+' — '+v.estado),el('pre','small',JSON.stringify(v,null,2)));externalButtons();}
async function externalLoad(){
 const id=$('externalId').value;externalRecord=null;$('externalDetail').replaceChildren();externalBusy=true;externalButtons();
 try{const v=await api('/ensayos-tecnicos/revision',{accion:'ver_externa',id});if($('externalId').value===id)externalShow(v);externalStatus('Referencia recuperada.');}catch(e){externalStatus(e.message);}finally{externalBusy=false;externalButtons();}
}
$('externalForm').onsubmit=async e=>{
 e.preventDefault();if(externalBusy)return;if(!confirm('Registrar referencia externa ficticia, sin modificar registros previos. ¿Continuar?'))return;
 externalBusy=true;externalButtons();try{const v=await api('/ensayos-tecnicos/revision',{accion:'crear_externa',entrada:read($('externalFields'))});$('externalId').value=String(v.id);await externalLoad();}catch(e){externalStatus(e.message);}finally{externalBusy=false;externalButtons();}
};
$('externalLoad').onclick=externalLoad;$('externalId').oninput=()=>{externalRecord=null;$('externalDetail').replaceChildren();externalButtons();};
async function externalReview(decision){
 if(externalBusy||!externalRecord)return;const v=externalRecord,note=$('externalNote').value.trim();
 if(!note||(decision==='revisada'&&!$('externalConfirm').checked)){externalStatus('Registra evidencia y confirma cotejo si apruebas.');return;}
 if(!confirm('Registrar decisión '+decision+' (piloto). ¿Continuar?'))return;
 externalBusy=true;externalButtons();try{await api('/ensayos-tecnicos/revision',{accion:'revisar_externa',id:v.id,hash:v.hash,decision,nota:note,confirmado:$('externalConfirm').checked});$('externalId').value=String(v.id);$('externalNote').value='';$('externalConfirm').checked=false;await externalLoad();}catch(e){externalStatus(e.message);}finally{externalBusy=false;externalButtons();}
}
$('externalApprove').onclick=()=>externalReview('revisada');$('externalReject').onclick=()=>externalReview('rechazada');


let myCompetence=new Set(),competenceBusy=false;
function competenceRender(v,root){
 root.replaceChildren(el('p','mt-2','Usuario #'+v.usuario_id+' · '+v.rol+' · '+(v.activo?'Activo':'Inactivo')));
 for(const r of v.competencias)root.append(el('p','small',r.codigo+' — '+(r.vigente?'vigente hasta '+r.vigente_hasta:r.accion+' / no vigente')+' — autorización #'+r.id+' — '+r.nota));
 if(!v.competencias.length)root.append(el('p','small','Sin competencias asignadas.'));
}
async function competenceMine(){
 try{const v=await api('/ensayos-tecnicos/revision',{accion:'mis_competencias'});myCompetence=new Set(v.competencias.filter(r=>r.vigente).map(r=>r.codigo));competenceRender(v,$('competenceMineOutput'));reviewButtons();externalButtons();}
 catch(e){myCompetence.clear();reviewButtons();externalButtons();$('competenceStatus').textContent=e.message;}
}
function competenceInit(codes){
 $('competenceWorkspace').hidden=false;$('competenceAdmin').hidden=technicalRole!=='administrador';
 for(const code of codes){const o=el('option','',code);o.value=code;$('competenceCode').append(o);}
 $('competenceMine').onclick=competenceMine;competenceMine();
}
async function competenceAction(action,decision){
 if(competenceBusy)return;competenceBusy=true;
 const status=$('competenceStatus'),id=$('competenceUser').value,code=$('competenceCode').value;
 try{const body={accion:action,usuario_id:id,codigo:code};
 if(action==='competencia_cambiar'){body.decision=decision;body.vigente_hasta=decision==='otorgada'?$('competenceExpiry').value:null;body.nota=$('competenceNote').value;if(!confirm('Registrar '+decision+' para usuario #'+id+' / '+code+' solo en piloto. ¿Continuar?'))return;}
 const v=await api('/ensayos-tecnicos/revision',body);
 if(action==='competencias')competenceRender(v,$('competenceOutput'));
 else if(action==='competencia_historial')$('competenceOutput').replaceChildren(el('pre','small',JSON.stringify(v,null,2)));
 else{competenceRender(await api('/ensayos-tecnicos/revision',{accion:'competencias',usuario_id:id}),$('competenceOutput'));$('competenceNote').value='';}
 status.textContent='Operación completada.';
 }catch(e){status.textContent=e.message;}finally{competenceBusy=false;}
}
$('competenceList').onclick=()=>competenceAction('competencias');
$('competenceGrant').onclick=()=>competenceAction('competencia_cambiar','otorgada');
$('competenceRevoke').onclick=()=>competenceAction('competencia_cambiar','revocada');
$('competenceHistory').onclick=()=>competenceAction('competencia_historial');


$('correctRefSave').onclick=async()=>{
 if(reviewBusy||!reviewRecord)return;const v=reviewRecord;
 if(!confirm('Conservar original y crear nueva versión de referencia. ¿Continuar?'))return;
 reviewLock(true);try{const r=await api('/ensayos-tecnicos/revision',{accion:'corregir_referencia',id:v.registro.id,hash:v.hash,nota:$('reviewNote').value,modo:$('correctRefMode').value,referencia_id:$('correctRefId').value,aplicabilidad:$('correctRefApplicability').value});$('reviewId').value=String(r.id);await reviewLoad();}catch(e){reviewStatus(e.message);}finally{reviewLock(false);}
};
let depCursor=null,depBusy=false,depKey=null;
function depStatus(t){$('depStatus').textContent=t;}
async function depSearch(next=false){
 if(depBusy)return;const origin=$('depOrigin').value,id=$('depId').value,key=origin+':'+id;
 if(next&&(depCursor===null||depKey!==key))return;
 depBusy=true;$('depNext').disabled=true;
 try{
 const r=await api('/ensayos-tecnicos/revision',{accion:'dependencias',origen:origin,id,despues:next?depCursor:0});
 if(key!==$('depOrigin').value+':'+$('depId').value)return;
 const root=$('depOutput');if(!next)root.replaceChildren();depKey=key;depCursor=r.siguiente;
 for(const v of r.resultados)root.append(el('p','small','#'+v.id+' v'+v.version+' · '+v.ensayo+' · '+(v.punto||'muestra')+' · '+v.revision+' · '+v.dependencias.estado+' — '+v.dependencias.motivo));
 depStatus('Candidatos examinados en esta página: '+r.examinados+'; coincidencias '+r.resultados.length+'; omitidos no piloto '+r.omitidos_no_piloto+'. '+(depCursor===null?'Fin de búsqueda.':'Hay más candidatos.'));
 }catch(e){depStatus(e.message);}finally{depBusy=false;$('depNext').disabled=depCursor===null;}
}
$('depSearch').onclick=()=>depSearch();$('depNext').onclick=()=>depSearch(true);
for(const key of ['depOrigin','depId'])$(key).oninput=()=>{depCursor=null;depKey=null;$('depNext').disabled=true;$('depOutput').replaceChildren();};
$('depRevoke').onclick=async()=>{
 if(depBusy)return;const origin=$('depOrigin').value,id=$('depId').value,note=$('depNote').value.trim();if(origin==='resultado'||!note){depStatus('Selecciona referencia propia/externa y motivo.');return;}
 if(!confirm('Revocar definitivamente en piloto. Se bloqueará reutilización; los registros históricos no se borran. ¿Continuar?'))return;
 depBusy=true;try{await api('/ensayos-tecnicos/revision',{accion:'revocar_referencia',origen:origin,id,nota:note});depStatus('Referencia revocada. Consulta dependientes.');depBusy=false;await depSearch();}catch(e){depStatus(e.message);}finally{depBusy=false;}
};


let drOt=null,drCursor=null,drBusy=false,drSelected=new Set(),drPreview=null,lrSelected=new Set(),lrCursor=null,lrOt=null,reportCatalog={},xrSelected=new Set(),erSelected=new Set(),xrCursor=null,erCursor=null;
const drStatus=t=>$('densityReportStatus').textContent=t;
function drButtons(){$('densityReportFind').disabled=drBusy;$('densityReportNext').disabled=drBusy||drCursor===null;$('densityReportPreview').disabled=drBusy||(drSelected.size+lrSelected.size+xrSelected.size+erSelected.size)===0||drSelected.size>60||lrSelected.size>20;$('densityReportPrint').disabled=drBusy||!drPreview;$('densityReportPdf').disabled=drBusy||!drPreview;$('archiveSave').disabled=drBusy||archiveBusy||!drPreview;$('labReportFind').disabled=drBusy;$('labReportNext').disabled=drBusy||lrCursor===null;$('extraReportFind').disabled=drBusy;$('expReportFind').disabled=drBusy;$('extraReportNext').disabled=drBusy||xrCursor===null;$('expReportNext').disabled=drBusy||erCursor===null;}
function drInvalidate(){drPreview=null;$('densityReportOutput').replaceChildren();drButtons();}
function drReset(){drOt=null;drCursor=null;drSelected.clear();lrSelected.clear();xrSelected.clear();erSelected.clear();xrCursor=null;erCursor=null;$('extraReportChoices').replaceChildren();$('expReportChoices').replaceChildren();lrCursor=null;lrOt=null;$('labReportChoices').replaceChildren();$('labReportNote').value='';$('densityReportHeader').replaceChildren();$('densityReportChoices').replaceChildren();drInvalidate();}
function drHeader(h){return 'OT '+(h.numero_ot||'#'+h.ot_id)+' | Cliente OT: '+h.cliente_ot+' | Obra: '+h.obra_ot+' | '+h.direccion_ot+', '+h.comuna_ot+' | Empresa actual: '+h.empresa_actual;}
async function drFind(next=false){
 if(drBusy)return;const ot=$('densityReportOt').value;
 if(!next&&drOt!==ot)drReset();else if(!next){drSelected.clear();$('densityReportChoices').replaceChildren();drInvalidate();}if(next&&(drOt!==ot||drCursor===null))return;
 drBusy=true;drButtons();try{
 const v=await api('/ensayos-tecnicos/revision',{accion:'informe_densidades_candidatos',ot_id:ot,despues:next?drCursor:0});
 if($('densityReportOt').value!==ot)return;
 drOt=ot;drCursor=v.siguiente;$('densityReportHeader').textContent=drHeader(v.encabezado);
 for(const r of v.controles){if(!reportAllows(r.metodo))continue;
 const w=el('label','d-block border-bottom py-2'),check=el('input','form-check-input me-2');check.type='checkbox';check.disabled=!r.elegible;check.checked=drSelected.has(r.id);
 check.onchange=()=>{if(check.checked){if(drSelected.size>=60){check.checked=false;drStatus('Máximo 60 controles');return;}drSelected.add(r.id);}else drSelected.delete(r.id);drInvalidate();};
 w.append(check,document.createTextNode('#'+r.id+' v'+r.version+' · '+r.codigo+' · '+r.metodo+(r.elegible?' · '+r.material+' · '+r.fecha:' · No elegible: '+r.motivo)));$('densityReportChoices').append(w);
 }
 drStatus('Selecciona controles revisados. '+(drCursor===null?'Fin de búsqueda.':'Hay más controles.'));
 }catch(e){drStatus(e.message);}finally{drBusy=false;drButtons();}
}
const drNumber=v=>v==null?'—':Number(v).toLocaleString('es-CL',{maximumFractionDigits:2});

function reportSvg(label,w=800,h=340){
 const ns='http://www.w3.org/2000/svg',svg=document.createElementNS(ns,'svg');
 svg.setAttribute('viewBox','0 0 '+w+' '+h);svg.setAttribute('role','img');svg.setAttribute('aria-label',label);svg.classList.add('report-vector');
 const add=(tag,attrs={},txt)=>{const e=document.createElementNS(ns,tag);for(const [k,x] of Object.entries(attrs))e.setAttribute(k,String(x));if(txt!==undefined)e.textContent=txt;svg.append(e);return e;};
 add('title',{},label);add('rect',{x:0,y:0,width:w,height:h,fill:'#fff'});return {svg,add};
}
const graphColors=['#173e65','#9d481a','#22674d','#744a8b'],graphDash=['','7 3','2 3','10 3 2 3'];
function graphTick(x){return Number(x).toLocaleString('es-CL',{maximumSignificantDigits:5});}
function reportGraph(g){
 const {svg,add}=reportSvg(g.titulo+' — '+g.eje_y+' / '+g.eje_x);
 const markers=g.marcadores||[],all=g.series.flatMap(s=>s.puntos).concat(markers),tx=x=>g.log_x?Math.log10(x):x;
 let lo=Math.min(...all.map(p=>tx(p.x))),hi=Math.max(...all.map(p=>tx(p.x))),y0=Math.min(...all.map(p=>p.y)),y1=Math.max(...all.map(p=>p.y));
 if(g.log_x){lo=Math.floor(lo);hi=Math.ceil(hi);}
 if(hi===lo){lo-=.5;hi+=.5;}
 if(g.limites_y){[y0,y1]=g.limites_y;}else{const pad=Math.max(.01,(y1-y0)*.08,Math.abs(y1)*.0001);y0-=pad;y1+=pad;}
 const L=90,R=770,T=33,B=282,X=x=>L+(R-L)*(tx(x)-lo)/(hi-lo),Y=y=>B-(B-T)*(y-y0)/(y1-y0);
 const text=(x,y,t,anchor='start',size=12)=>add('text',{x,y,'font-size':size,'text-anchor':anchor,fill:'#222'},t);
 text(L,20,g.eje_y);
 for(let i=0;i<=5;i++){const val=y0+(y1-y0)*i/5,y=Y(val);add('line',{x1:L,y1:y,x2:R,y2:y,stroke:'#d3d8dd'});text(L-7,y+4,graphTick(val),'end',11);}
 if(g.log_x){
 for(let p=lo;p<=hi;p++){const a=10**p;for(const k of [1,2,5]){const val=a*k;if(tx(val)>hi)continue;const x=X(val);add('line',{x1:x,x2:x,y1:T,y2:B,stroke:k===1?'#c2c9d0':'#e5e8ec'});if(k===1||hi-lo<=4)text(x,B+17,graphTick(val),'middle',10);}}
 }else for(let i=0;i<=5;i++){const val=lo+(hi-lo)*i/5,x=X(val);add('line',{x1:x,x2:x,y1:T,y2:B,stroke:'#e1e5e9'});text(x,B+17,graphTick(val),'middle',11);}
 add('rect',{x:L,y:T,width:R-L,height:B-T,fill:'none',stroke:'#424b53'});
 g.series.forEach((s,i)=>{const color=graphColors[i%4],dash=graphDash[i%4];
 if(s.puntos.length>1)add('polyline',{points:s.puntos.map(p=>X(p.x)+','+Y(p.y)).join(' '),fill:'none',stroke:color,'stroke-width':2.2,'stroke-dasharray':dash});
 s.puntos.forEach(p=>add('circle',{cx:X(p.x),cy:Y(p.y),r:3,fill:color}));});
 for(const p of markers){const x=X(p.x),y=Y(p.y);add('polygon',{points:(x-6)+','+y+' '+x+','+(y-6)+' '+(x+6)+','+y+' '+x+','+(y+6),fill:'#fff',stroke:'#111','stroke-width':2});}
 text((L+R)/2,323,g.eje_x,'middle',13);
 const root=el('figure','report-chart');root.append(svg);const legend=el('figcaption','small');
 g.series.forEach((s,i)=>{const span=el('span','me-3',String(i+1)+'. '+s.nombre+' · '+(['continua','segmentada','punteada','mixta'][i%4]));span.style.color=graphColors[i%4];legend.append(span);});
 for(const m of markers)legend.append(el('p','','◇ '+m.nombre+': '+graphTick(m.x)+' / '+graphTick(m.y)));
 root.append(legend,el('p','small',g.nota));return root;
}
function reportProfile(p){
 const {svg,add}=reportSvg('Perfil estratigráfico proporcional — tramo '+p.tramo,800,340);
 const top=35,bottom=302,Y=d=>top+(bottom-top)*(d-p.desde_m)/(p.hasta_m-p.desde_m);
 const text=(x,y,t,anchor='start')=>add('text',{x,y,'font-size':12,'text-anchor':anchor,fill:'#222'},t);
 text(15,20,'Profundidad (m)');
 p.estratos.forEach((r,i)=>{const y=Y(r.desde_m),h=Y(r.hasta_m)-y;add('rect',{x:110,y,width:145,height:h,fill:i%2?'#dce1e5':'#aebbc4',stroke:'#384550'});
 if(h>=14)text(182,y+h/2+4,'E'+(i+1),'middle');});
 for(let i=0;i<=5;i++){const d=p.desde_m+(p.hasta_m-p.desde_m)*i/5,y=Y(d);add('line',{x1:95,x2:110,y1:y,y2:y,stroke:'#444'});text(90,y+4,graphTick(d),'end');}
 for(const m of p.muestras){const a=Y(m.desde_m),b=Y(m.hasta_m);add('line',{x1:270,x2:270,y1:a,y2:b,stroke:'#9d481a','stroke-width':3});add('circle',{cx:270,cy:(a+b)/2,r:3,fill:'#9d481a'});}
 for(const w of p.napa_observada){const y=Y(w.profundidad_m);add('line',{x1:105,x2:290,y1:y,y2:y,stroke:'#173e65','stroke-width':2,'stroke-dasharray':'7 4'});}
 text(325,50,'Tramo '+p.tramo+': '+graphTick(p.desde_m)+'–'+graphTick(p.hasta_m)+' m');
 p.estratos.forEach((r,i)=>text(325,77+i*25,'E'+(i+1)+' · '+graphTick(r.desde_m)+' a '+graphTick(r.hasta_m)+' m'));
 text(325,245,'Naranja: intervalo de muestra.');
 text(325,266,'Azul discontinuo: napa observada.');
 text(325,287,'Rellenos esquemáticos, no simbología normativa.');
 const root=el('figure','report-chart');root.append(svg);
 for(const [i,r] of p.estratos.entries())root.append(el('p','small','E'+(i+1)+' · '+r.codigo+' · '+graphTick(r.desde_m)+'–'+graphTick(r.hasta_m)+' m · Color declarado: '+r.color));
 root.append(el('p','small','Las descripciones completas, identificación de muestras y fechas de napa se conservan en las tablas del mismo informe. No observar napa no demuestra ausencia de agua.'));
 return root;
}
function reportVisualPage(v,p){
 const r=p.origen_grafico,sheet=el('article','density-report-sheet');
 sheet.append(el('p','density-report-mark',v.leyenda),el('h3','',p.seccion==='perfil'?'Perfil de estratigrafía':p.grafico.titulo),el('p','',drHeader(p.encabezado)),el('p','','Página '+p.pagina+' de '+p.total_paginas+' | '+r.identificacion+' · '+r.fecha+' | '+(p.seccion==='perfil'?'Exploración':'Resultado')+' #'+r.id+' v'+r.version+' · Revisión #'+r.revision.evento_id));
 if(r.es_antecedente)sheet.append(el('p','','Antecedente: OT '+(r.ot_origen??'sin vínculo')+' — '+r.justificacion));
 sheet.append(p.seccion==='perfil'?reportProfile(p.perfil):reportGraph(p.grafico));
 if(p.fin_informe)sheet.append(el('p','density-report-mark','FIN DEL INFORME PRELIMINAR — NO VÁLIDO'));return sheet;
}

function drRender(v){
 const root=$('densityReportOutput');root.replaceChildren();
 for(const p of v.paginas){
 if(p.seccion==='grafico'||p.seccion==='perfil'){root.append(reportVisualPage(v,p));continue;}if(p.seccion==='laboratorio'){root.append(lrRender(v,p));continue;}if(p.seccion==='complementario'){root.append(extraRender(v,p));continue;}
 const sheet=el('article','density-report-sheet');sheet.append(el('p','density-report-mark',v.leyenda),el('h3','','Densidades en terreno — '+((p.metodo||v.metodo)==='S14'?'Método nuclear':'Cono de arena')),el('p','',drHeader(p.encabezado)),el('p','','Generado UTC: '+v.generado_utc+' | Página '+p.pagina+' de '+p.total_paginas+' | Controles: '+v.cantidad));
 const table=el('table'),head=el('thead'),hr=el('tr');
 for(const label of ['Control / fecha','Ubicación, estructura y capa','Material y procedencia','Densidades kg/m³ / humedad %','Referencia / resultado %','Trazabilidad'])hr.append(el('th','',label));head.append(hr);table.append(head);const tbody=el('tbody');
 for(const r of p.controles){
 const c=r.contexto.comunes,x=r.contexto.punto,m=r.contexto.material,d=r.resultados,ref=r.referencia;
 const source=ref.origen==='externo'?[ref.documento.laboratorio,'Informe '+ref.documento.informe+' v'+ref.documento.version_documento,'Muestra '+ref.documento.muestra].join(' · '):ref.fuentes.map(s=>'Resultado '+s.resultado_id+' v'+s.version).join(' / ');
 const values=ref.metodo==='proctor'?'DMCS '+drNumber(ref.valores.dmcs_kg_m3)+'; compactación '+drNumber(d.compactacion_pct):'Mín '+drNumber(ref.valores.dmin_kg_m3)+'; máx '+drNumber(ref.valores.dmax_kg_m3)+'; DR '+drNumber(d.densidad_relativa_pct);
 const tr=el('tr');for(const value of [r.codigo+' · '+r.fecha+(x.hora?' '+x.hora:''),[x.ubicacion,x.sector,x.estructura,'Capa '+x.capa,x.kilometraje,x.lado,'Prof. '+drNumber(x.profundidad_cm)+' cm',x.espesor_cm!=null?'Esp. '+drNumber(x.espesor_cm)+' cm':null].filter(Boolean).join(' · '),[m.nombre,m.identificacion,m.tipo,m.procedencia,m.proveedor].filter(Boolean).join(' · ')||'—','Húmeda '+drNumber(d.dch_kg_m3)+'; seca '+drNumber(d.dcs_kg_m3)+'; humedad '+drNumber(d.humedad_pct),ref.origen+' #'+ref.id+' · '+source+' · '+values,'Registro #'+r.resultado_id+' v'+r.version+' · Revisión #'+r.revision.evento_id+' · usuario '+r.revision.actor_id+' · '+c.ejecutor+' · '+c.equipo])tr.append(el('td','',value));tbody.append(tr);
 }
 table.append(tbody);sheet.append(table,el('p','','Valores mostrados con hasta dos decimales; redondeo y método por validar. Sin declaración de conformidad.'));
 if(p.fin_informe)sheet.append(el('p','density-report-mark','FIN DEL INFORME PRELIMINAR — NO VÁLIDO'));
 root.append(sheet);
 }
}

const labNames={S02:'Humedad',S03:'Límite líquido',S04:'Límite plástico',S14:'Densidad nuclear',S15:'Densidad cono de arena',S16:'Calicata / napa',S17:'Infiltración',S18:'Control cono dinámico',S35:'Absorción',S36:'Penetrómetro',S37:'Espesor de carpetas',S38:'Condición de filtro',S01:'Granulometría',S09:'Proctor normal',S10:'Proctor modificado',S11:'Densidad mínima',S12:'Densidad máxima',S13:'CBR'};
async function lrFind(next=false){
 if(drBusy)return;const ot=$('densityReportOt').value;
 if(drOt!==ot){drReset();drOt=ot;}
 if(next&&(lrOt!==ot||lrCursor===null))return;
 if(!next){lrSelected.clear();$('labReportChoices').replaceChildren();drInvalidate();}
 drBusy=true;drButtons();
 try{
 const v=await api('/ensayos-tecnicos/revision',{accion:'informe_laboratorio_candidatos',ot_id:ot,despues:next?lrCursor:0});
 if($('densityReportOt').value!==ot)return;lrOt=ot;lrCursor=v.siguiente;$('densityReportHeader').textContent=drHeader(v.encabezado);
 for(const r of v.ensayos){if(!reportAllows(r.metodo))continue;const w=el('label','d-block border-bottom py-2'),check=el('input','form-check-input me-2');check.type='checkbox';check.disabled=!r.elegible;check.checked=lrSelected.has(r.id);check.onchange=()=>{if(check.checked){if(lrSelected.size>=20){check.checked=false;drStatus('Máximo 20 ensayos');return;}lrSelected.add(r.id);}else lrSelected.delete(r.id);drInvalidate();};
 w.append(check,document.createTextNode('#'+r.id+' v'+r.version+' · '+(labNames[r.metodo]||r.metodo)+' · Muestra '+r.codigo+(r.elegible?' · '+r.material+(r.antecedente?' · Antecedente (OT origen '+(r.ot_origen??'sin vínculo')+')':' · Esta OT'):' · No elegible: '+r.motivo)));$('labReportChoices').append(w);}
 drStatus('Ensayos recuperados. '+(lrCursor===null?'Fin de búsqueda.':'Hay más ensayos.'));
 }catch(e){drStatus(e.message);}finally{drBusy=false;drButtons();}
}
function lrRender(v,p){
 const r=p.ensayo,sheet=el('article','density-report-sheet');sheet.append(el('p','density-report-mark',v.leyenda),el('h3','',labNames[r.metodo]||r.metodo),el('p','',drHeader(p.encabezado)),el('p','','Generado UTC: '+v.generado_utc+' | Página '+p.pagina+' de '+p.total_paginas));
 sheet.append(el('p','','Muestra '+r.muestra+' (#'+r.muestra_id+') · Fecha muestra '+r.fecha_muestra+' · Ensayo '+r.fecha),el('p','',Object.entries(r.material).filter(([k,x])=>x!=null).map(([k,x])=>k+': '+x).join(' · ')),el('p','',r.es_antecedente?'Antecedente de obra, OT origen '+(r.ot_origen??'sin vínculo')+' — '+r.justificacion_antecedente:'Ejecución vinculada a esta OT'),el('p','','Resultado #'+r.resultado_id+' v'+r.version+' · Revisión #'+r.revision.evento_id+' · Usuario '+r.revision.actor_id));
 const labels={pasa_5:'Pasa 5 mm (%)',pasa_008:'Pasa 0,08 mm (%)',sobretamano_pct:'Sobretamaño (%)',dmcs:'DMCS (kg/m³)',ho:'Humedad óptima (%)',dmin:'Densidad mínima (kg/m³)',dmax:'Densidad máxima (kg/m³)',cbr_objetivo:'CBR objetivo (%)',densidad_objetivo_kg_m3:'Densidad objetivo (kg/m³)'};
 sheet.append(el('p','',Object.entries(r.resultados).map(([k,x])=>(labels[k]||k)+': '+(typeof x==='number'?drNumber(x):String(x??'—'))).join(' | ')));
 const columns=r.metodo==='S01'?[['tamiz_mm','Tamiz (mm)'],['retenido_g','Retenido (g)'],['retenido_pct','Retenido (%)'],['pasa_pct','Pasa (%)']]:r.metodo==='S13'?[['densidad_seca_kg_m3','DCS (kg/m³)'],['cbr_254_pct','CBR 2,54 (%)'],['cbr_508_pct','CBR 5,08 (%)'],['cbr_seleccionado_pct','CBR seleccionado (%)']]:Object.keys(r.serie[0]||{}).filter(k=>r.serie.every(x=>x[k]===null||typeof x[k]==='number'||typeof x[k]==='string')).slice(0,8).map(k=>[k,k.replaceAll('_',' ')]);
 const table=el('table'),head=el('tr');for(const [,label] of columns)head.append(el('th','',label));table.append(head);
 for(const row of r.serie){const tr=el('tr');for(const [key] of columns){const x=row[key];tr.append(el('td','',typeof x==='number'?drNumber(x):String(x??'—')));}table.append(tr);}if(columns.length)sheet.append(table);
 for(const source of Object.values(r.fuentes))if(source?.resultado_id)sheet.append(el('p','','Fuente: resultado #'+source.resultado_id+' v'+source.version));
 if(r.referencia_consultada)sheet.append(el('p','',r.referencia_consultada));for(const warning of r.avisos)sheet.append(el('p','',warning));
 sheet.append(el('p','','Presentación provisional. Sin declaración de conformidad.'));if(p.fin_informe)sheet.append(el('p','density-report-mark','FIN DEL INFORME PRELIMINAR — NO VÁLIDO'));return sheet;
}
$('labReportFind').onclick=()=>lrFind();$('labReportNext').onclick=()=>lrFind(true);$('labReportNote').oninput=drInvalidate;


function reportAllows(code){
 const d=reportCatalog[$('reportType').value];if(!d)return true;
 return d.requeridos.includes(code)||(d.requeridos.includes('S01')&&['S02','S03','S04'].includes(code));
}
function reportTypeInit(data){
 reportCatalog=data||{};for(const [id,d] of Object.entries(reportCatalog)){const o=el('option','',d.nombre+' — '+d.formato_original);o.value=id;$('reportType').append(o);}
 $('reportType').onchange=()=>{drReset();const d=reportCatalog[$('reportType').value];$('reportRequired').textContent=d?'Secciones requeridas: '+d.requeridos.map(s=>labNames[s]||s).join(' + ')+'. Mapeo piloto, no autorización oficial.':'Composición libre para pruebas.';};
}
async function xrFind(kind,next=false){
 if(drBusy)return;const ot=$('densityReportOt').value,ex=kind==='exploracion',root=$(ex?'expReportChoices':'extraReportChoices'),set=ex?erSelected:xrSelected;
 if(drOt!==ot){drReset();drOt=ot;}
 const cursor=ex?erCursor:xrCursor;if(next&&cursor===null)return;
 if(!next){set.clear();root.replaceChildren();drInvalidate();}
 drBusy=true;drButtons();const type=$('reportType').value;
 try{
 const v=await api('/ensayos-tecnicos/revision',{accion:'informe_extra_candidatos',ot_id:ot,clase:kind,despues:next?cursor:0});
 if($('densityReportOt').value!==ot||$('reportType').value!==type)return;
 if(ex)erCursor=v.siguiente;else xrCursor=v.siguiente;$('densityReportHeader').textContent=drHeader(v.encabezado);
 for(const r of v.registros){if(!reportAllows(r.metodo))continue;const w=el('label','d-block border-bottom py-2'),check=el('input','form-check-input me-2');check.type='checkbox';check.disabled=!r.elegible;check.checked=set.has(r.id);
 check.onchange=()=>{if(check.checked){if(set.size>=(ex?10:20)){check.checked=false;drStatus('Máximo alcanzado');return;}set.add(r.id);}else set.delete(r.id);drInvalidate();};
 w.append(check,document.createTextNode('#'+r.id+' v'+r.version+' · '+labNames[r.metodo]+' · '+r.codigo+(r.elegible?' · '+r.fecha:' · No elegible: '+r.motivo)));root.append(w);}
 drStatus('Registros recuperados. '+(v.siguiente===null?'Fin de búsqueda.':'Hay más registros.'));
 }catch(e){drStatus(e.message);}finally{drBusy=false;drButtons();}
}
function extraRender(v,p){
 const r=p.registro,sheet=el('article','density-report-sheet'),name=v.tipo_informe?.id==='I17'?'Napa freática':labNames[r.metodo];
 sheet.append(el('p','density-report-mark',v.leyenda),el('h3','',name),el('p','',drHeader(p.encabezado)),el('p','','Página '+p.pagina+' de '+p.total_paginas+' | '+r.codigo+' · '+r.fecha+' | Registro #'+r.id+' v'+r.version+' · Revisión #'+r.revision.evento_id));
 const fmt=x=>typeof x==='number'?drNumber(x):x===null?'—':typeof x==='object'?JSON.stringify(x):String(x);
 const pair=(obj,labels={})=>Object.entries(obj).filter(([k,x])=>x!==null&&x!=='').map(([k,x])=>(labels[k]||k.replaceAll('_',' '))+': '+fmt(x)).join(' · ');
 if(Object.keys(r.material).length)sheet.append(el('p','',pair(r.material)));
 sheet.append(el('p','',pair(r.campos,r.etiquetas)));
 if(Object.keys(r.resultados).length)sheet.append(el('p','','Resultados registrados: '+pair(r.resultados)+' (campos sin valor: no disponibles; no se infiere cumplimiento).'));
 if(p.tabla){sheet.append(el('h3','',p.tabla.nombre));const table=el('table');
 for(const row of p.tabla.filas){const tr=el('tr');tr.append(el('td','',pair(row,p.tabla.columnas)));table.append(tr);}sheet.append(table);}
 if(r.referencia_consultada)sheet.append(el('p','',r.referencia_consultada));for(const w of r.avisos)sheet.append(el('p','',w));
 if(p.fin_informe)sheet.append(el('p','density-report-mark','FIN DEL INFORME PRELIMINAR — NO VÁLIDO'));return sheet;
}
$('extraReportFind').onclick=()=>xrFind('resultado');$('extraReportNext').onclick=()=>xrFind('resultado',true);$('expReportFind').onclick=()=>xrFind('exploracion');$('expReportNext').onclick=()=>xrFind('exploracion',true);

async function drGenerate(print=false){
 if(drBusy||(!drSelected.size&&!lrSelected.size&&!xrSelected.size&&!erSelected.size)||drOt!==$('densityReportOt').value)return;
 const ot=drOt,ids=[...drSelected],lab=[...lrSelected],extra=[...xrSelected],explorations=[...erSelected],type=$('reportType').value,note=$('labReportNote').value;drBusy=true;drInvalidate();
 try{
 const v=await api('/ensayos-tecnicos/revision',{accion:'informe_compuesto_previo',ot_id:ot,laboratorio:lab,terreno:ids,complementarios:extra,exploraciones:explorations,tipo_informe:type,justificacion:note});
 if(drOt!==ot||$('densityReportOt').value!==ot||JSON.stringify([...drSelected])!==JSON.stringify(ids)||JSON.stringify([...lrSelected])!==JSON.stringify(lab)||$('labReportNote').value!==note||$('reportType').value!==type||JSON.stringify([...xrSelected])!==JSON.stringify(extra)||JSON.stringify([...erSelected])!==JSON.stringify(explorations))return;
 drRender(v);drPreview=v;drStatus(v.cantidad+' resultados; '+v.paginas.length+' páginas previstas. No válido para emisión.');
 if(print){document.body.classList.add('density-report-print');try{window.print();}finally{document.body.classList.remove('density-report-print');}}
 }catch(e){drStatus(e.message);}finally{drBusy=false;drButtons();}
}

async function drDownloadPdf(){
 if(drBusy||!drPreview||drOt!==$('densityReportOt').value)return;
 const ot=drOt,body={accion:'informe_compuesto_pdf',ot_id:ot,laboratorio:[...lrSelected],terreno:[...drSelected],complementarios:[...xrSelected],exploraciones:[...erSelected],tipo_informe:$('reportType').value,justificacion:$('labReportNote').value};
 const current=()=>JSON.stringify([drOt,$('densityReportOt').value,[...lrSelected],[...drSelected],[...xrSelected],[...erSelected],$('reportType').value,$('labReportNote').value]);
 const key=current();drBusy=true;drButtons();
 try{
 const response=await fetch('./api/ensayos-tecnicos/revision',{method:'POST',credentials:'same-origin',cache:'no-store',headers:{'Content-Type':'application/json','X-CSRF-Token':csrf},body:JSON.stringify({...body,csrf})});
 if(!response.ok){const error=await response.json();throw Error(error.error||'No se generó el PDF');}
 if(!response.headers.get('Content-Type')?.startsWith('application/pdf'))throw Error('Respuesta PDF inválida');
 const blob=await response.blob();if(current()!==key)return;
 const url=URL.createObjectURL(blob),a=el('a');a.href=url;a.download='controlab-piloto-ot-'+ot+'.pdf';document.body.append(a);a.click();a.remove();setTimeout(()=>URL.revokeObjectURL(url),1000);
 drStatus('PDF preliminar generado en servidor. No válido para emisión.');
 }catch(e){drInvalidate();drStatus(e.message);}finally{drBusy=false;drButtons();}
}
$('densityReportPdf').onclick=drDownloadPdf;

$('densityReportOt').oninput=drReset;$('densityReportFind').onclick=()=>drFind();$('densityReportNext').onclick=()=>drFind(true);$('densityReportPreview').onclick=()=>drGenerate();$('densityReportPrint').onclick=()=>drGenerate(true);


let archiveBusy=false,archiveCurrent=null,archiveCursor=null,archiveOt=null,archiveRequest=null;
const archiveStatus=t=>$('archiveStatus').textContent=t;
function archiveButtons(){
 $('archiveSave').disabled=drBusy||archiveBusy||!drPreview;
 $('archiveList').disabled=archiveBusy;$('archiveNext').disabled=archiveBusy||archiveCursor===null;
 $('archiveLoad').disabled=archiveBusy;$('archiveGet').disabled=archiveBusy||archiveCurrent?.vigencia?.estado!=='vigente';
 $('archiveHistorical').disabled=archiveBusy||!archiveCurrent;
 $('archiveReview').disabled=archiveBusy||!archiveCurrent||archiveCurrent.vigencia.estado!=='vigente'||!!archiveCurrent.revision||archiveCurrent.autor_id===technicalUserId;
}
function archiveSelection(){
 return {ot_id:$('densityReportOt').value,laboratorio:[...lrSelected],terreno:[...drSelected],complementarios:[...xrSelected],exploraciones:[...erSelected],tipo_informe:$('reportType').value,justificacion:$('labReportNote').value,anterior_id:$('archivePrevious').value||null,motivo:$('archiveReason').value.trim()};
}
async function archiveSave(){
 if(archiveBusy||drBusy||!drPreview)return;
 const payload=archiveSelection(),key=JSON.stringify(payload);
 if(!confirm(payload.anterior_id?'Crear nueva versión conservando original y número piloto. ¿Continuar?':'Archivar PDF y asignar nuevo correlativo PILOTO. ¿Continuar?'))return;
 // Preserve UUID across transport failures and retries of exactly the same selection.
 if(!archiveRequest||archiveRequest.key!==key)archiveRequest={key,uuid:crypto.randomUUID()};
 archiveBusy=true;archiveButtons();
 try{const r=await api('/ensayos-tecnicos/revision',{accion:'archivo_crear',...payload,uuid:archiveRequest.uuid});$('archiveId').value=String(r.version_id);archiveStatus(r.numero+' v'+r.version+(r.repetido?' — envío ya archivado':' — archivado'));
 archiveBusy=false;await archiveLoad();
 }catch(e){archiveStatus(e.message);}finally{archiveBusy=false;archiveButtons();}
}
async function archiveList(next=false){
 if(archiveBusy)return;const ot=$('densityReportOt').value;if(next&&(archiveOt!==ot||archiveCursor===null))return;
 if(!next){archiveCursor=null;$('archiveOutput').replaceChildren();}
 archiveBusy=true;archiveButtons();
 try{const v=await api('/ensayos-tecnicos/revision',{accion:'archivo_listar',ot_id:ot,antes:next?archiveCursor:0});
 if($('densityReportOt').value!==ot)return;archiveOt=ot;archiveCursor=v.siguiente;
 for(const r of v.versiones){const b=el('button','btn btn-outline-secondary btn-sm d-block mt-1',r.numero+' v'+r.version+' — ID '+r.version_id+' — '+r.creado_el);b.type='button';b.onclick=()=>{$('archiveId').value=String(r.version_id);archiveLoad();};$('archiveOutput').append(b);}
 archiveStatus(v.versiones.length+' versiones en esta página.');
 }catch(e){archiveStatus(e.message);}finally{archiveBusy=false;archiveButtons();}
}
async function archiveLoad(){
 if(archiveBusy)return;const id=$('archiveId').value;archiveCurrent=null;$('archiveDetail').replaceChildren();archiveBusy=true;archiveButtons();
 try{const v=await api('/ensayos-tecnicos/revision',{accion:'archivo_ver',id});if($('archiveId').value!==id)return;archiveCurrent=v;
 $('archiveDetail').append(el('p','fw-bold',v.numero+' v'+v.version+' — '+v.vigencia.estado),el('p','small',v.vigencia.motivo),el('p','small','SHA-256 PDF: '+v.pdf_hash),el('p','small',v.revision?'Constancia de revisión por usuario #'+v.revision.actor_id+' — '+v.revision.fecha:'Sin constancia de revisión'));
 if(v.motivo_version)$('archiveDetail').append(el('p','small','Motivo: '+v.motivo_version));
 }catch(e){archiveStatus(e.message);}finally{archiveBusy=false;archiveButtons();}
}
async function archiveGet(historico=false){
 if(archiveBusy||!archiveCurrent)return;const v=archiveCurrent;if(historico&&!confirm('Descargar copia original archivada, solo para auditoría. Puede no estar vigente. ¿Continuar?'))return;
 archiveBusy=true;archiveButtons();try{
 const r=await fetch('./api/ensayos-tecnicos/revision',{method:'POST',credentials:'same-origin',cache:'no-store',headers:{'Content-Type':'application/json','X-CSRF-Token':csrf},body:JSON.stringify({accion:'archivo_pdf',id:v.version_id,historico,csrf})});
 if(!r.ok){const e=await r.json();throw Error(e.error||'Archivo no disponible');}if(!r.headers.get('Content-Type')?.startsWith('application/pdf'))throw Error('Respuesta PDF inválida');
 const blob=await r.blob();if($('archiveId').value!==String(v.version_id))return;
 const url=URL.createObjectURL(blob),a=el('a');a.href=url;a.download=v.numero+'-v'+v.version+(historico?'-HISTORICO':'')+'.pdf';document.body.append(a);a.click();a.remove();setTimeout(()=>URL.revokeObjectURL(url),1000);
 archiveStatus('Copia exacta descargada. No válida para emisión.');
 }catch(e){archiveStatus(e.message);}finally{archiveBusy=false;archiveButtons();}
}
async function archiveReview(){
 if(archiveBusy||!archiveCurrent)return;const v=archiveCurrent,note=$('archiveReviewNote').value.trim();
 if(!$('archiveConfirm').checked||note.length<8){archiveStatus('Confirma cotejo e indica evidencia.');return;}
 if(!confirm('Registrar constancia de esta versión exacta. No es firma electrónica ni aprobación oficial. ¿Continuar?'))return;
 archiveBusy=true;archiveButtons();try{await api('/ensayos-tecnicos/revision',{accion:'archivo_revisar',id:v.version_id,pdf_hash:v.pdf_hash,nota:note,confirmado:true});$('archiveReviewNote').value='';$('archiveConfirm').checked=false;archiveBusy=false;await archiveLoad();archiveStatus('Constancia registrada.');}catch(e){archiveStatus(e.message);}finally{archiveBusy=false;archiveButtons();}
}
$('archiveSave').onclick=archiveSave;$('archiveList').onclick=()=>archiveList();$('archiveNext').onclick=()=>archiveList(true);$('archiveLoad').onclick=archiveLoad;$('archiveGet').onclick=()=>archiveGet();$('archiveHistorical').onclick=()=>archiveGet(true);$('archiveReview').onclick=archiveReview;
$('archiveId').oninput=()=>{archiveCurrent=null;$('archiveDetail').replaceChildren();archiveButtons();};
$('densityReportOt').addEventListener('input',()=>{archiveCurrent=null;archiveCursor=null;archiveOt=null;$('archiveOutput').replaceChildren();$('archiveDetail').replaceChildren();$('archivePrevious').value='';$('archiveReason').value='';$('archiveId').value='';archiveButtons();});


let opBusy=false,opCandidate=null;
const opStatus=t=>$('opStatus').textContent=t;
function opInvalidate(){opCandidate=null;$('opCandidate').replaceChildren();$('opBind').disabled=true;}
function opRender(v){
 const root=$('opSummary');root.replaceChildren();root.append(el('p','fw-bold',drHeader(v.encabezado)),el('p','','Servicios contratados: '+v.servicios.map(s=>s.servicio_nombre+' × '+s.cantidad+' '+s.unidad).join(' | ')),el('p','','Informes archivados (familias; no implica entrega): '+v.informes_archivados));
 root.append(el('p','',Object.entries(v.conteos).map(([k,n])=>k.replaceAll('_',' ')+': '+n).join(' | ')));
 for(const w of v.avisos)root.append(el('p','alert alert-warning',w));
 if(v.por_preparar)root.append(el('p','','Faltan preparar las tareas.'));
 const table=el('table','table table-sm'),head=el('tr');for(const h of ['Tarea','Servicio / método','Estado','Resultado'])head.append(el('th','',h));table.append(head);
 for(const t of v.tareas){const tr=el('tr');for(const x of ['#'+t.id,t.servicio+' · '+t.alternativas+' · '+t.ordinal,t.estado.replaceAll('_',' '),t.resultado_id===null?'—':'#'+t.resultado_id])tr.append(el('td','',x));table.append(tr);}root.append(table);
}
async function opFind(prepare=false){
 if(opBusy)return;const ot=$('opOt').value;if(prepare&&!confirm('Preparar tareas de esta OT desde los servicios actuales, sin generar resultados. ¿Continuar?'))return;
 opBusy=true;opInvalidate();try{const v=await api('/ensayos-tecnicos/revision',{accion:prepare?'operacion_preparar':'operacion_resumen',ot_id:ot});if($('opOt').value===ot)opRender(v);opStatus('Consulta completada. Emisión oficial y entrega bloqueadas.');}catch(e){opStatus(e.message);}finally{opBusy=false;}
}
async function opInspect(){
 if(opBusy)return;opInvalidate();const id=$('opResult').value;opBusy=true;try{const r=await api('/ensayos-tecnicos/revision',{accion:'ver',tipo:'resultado',id});if($('opResult').value!==id)return;
 opCandidate={id,hash:r.hash,ot:$('opOt').value,task:$('opTask').value};$('opCandidate').textContent='Resultado #'+id+' · '+r.registro.ensayo_codigo+' v'+r.registro.version+' · '+r.revision+' · Comprueba OT, tarea y muestra antes de vincular.';$('opBind').disabled=false;
 }catch(e){opStatus(e.message);}finally{opBusy=false;}
}
async function opBind(){
 if(opBusy||!opCandidate)return;const c=opCandidate;if(c.ot!==$('opOt').value||c.task!==$('opTask').value||c.id!==$('opResult').value)return;
 if(!confirm('Vincular esta ejecución existente a la tarea seleccionada. No se creará otro ensayo. ¿Continuar?'))return;
 opBusy=true;try{await api('/ensayos-tecnicos/revision',{accion:'operacion_vincular',ot_id:c.ot,tarea_id:c.task,id:c.id,hash:c.hash});opBusy=false;await opFind();opStatus('Ejecución vinculada.');}catch(e){opStatus(e.message);}finally{opBusy=false;opInvalidate();}
}
$('opFind').onclick=()=>opFind();$('opPrepare').onclick=()=>opFind(true);$('opInspect').onclick=opInspect;$('opBind').onclick=opBind;
for(const id of ['opOt','opTask','opResult'])$(id).oninput=()=>{opInvalidate();if(id==='opOt')$('opSummary').replaceChildren();};

(async()=>{try{const s=await api('/session',{});if(!s.autenticado||!['administrador','laboratorista','digitador'].includes(s.rol))throw Error('Acceso técnico de pruebas requerido');csrf=s.csrf;
 const v=await api('/ensayos-tecnicos/definiciones');technicalUserId=Number(v.usuario_id);technicalRole=v.rol;defs=v.definiciones;for(const d of defs){const o=el('option','',d.nombre);o.value=d.id;$('definition').append(o);}
 $('relativeDensity').hidden=!v.guardado_habilitado;$('classification').hidden=!v.guardado_habilitado;$('saveSection').hidden=!v.guardado_habilitado;$('workspace').hidden=false;const d=new Date();$('date').value=[d.getFullYear(),String(d.getMonth()+1).padStart(2,'0'),String(d.getDate()).padStart(2,'0')].join('-');render();fieldInit(v.terreno,v.guardado_habilitado);expInit(v.exploracion,v.guardado_habilitado);waterInit(v.hidraulica,v.guardado_habilitado);$('reviewWorkspace').hidden=!v.guardado_habilitado;if(v.guardado_habilitado){externalInit(v.referencia_externa);competenceInit(v.codigos_competencia);$('dependencyWorkspace').hidden=false;$('densityReportWorkspace').hidden=false;reportTypeInit(v.tipos_informe);drButtons();$('operationalWorkspace').hidden=false;$('opPrepare').hidden=technicalRole!=='administrador';$('opLink').hidden=technicalRole!=='administrador';}
 }catch(e){notice(e.message+' — ingresa desde el sistema existente.');}})();
})();