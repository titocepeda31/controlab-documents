(()=>{'use strict';
const $=id=>document.getElementById(id);
const el=(tag,cls='',txt='')=>{const e=document.createElement(tag);e.className=cls;e.textContent=txt;return e;};
let csrf='',defs=[],active=null,uuid=null,busy=false,saved=false;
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
function table(t){
 const section=el('section','border rounded p-3 mb-3');section.dataset.table=t.key;
 section.append(el('h2','h3',t.label));const rows=el('div','technical-rows');section.append(rows);
 const add=el('button','btn btn-outline-secondary btn-sm','Agregar lectura');add.type='button';
 function controls(){add.disabled=rows.children.length>=t.max_rows;for(const b of rows.querySelectorAll('.remove-row'))b.disabled=rows.children.length<=t.min_rows;}
 function append(){if(rows.children.length>=t.max_rows)return;const row=el('div','border-bottom py-2');row.dataset.row='1';
  const grid=el('div','row g-2');for(const f of t.campos){const c=el('div','col-md');c.append(field(f));grid.append(c);}
  const del=el('button','btn btn-sm btn-link text-danger remove-row','Quitar lectura');del.type='button';del.onclick=()=>{if(rows.children.length>t.min_rows){row.remove();controls();invalidate();}};
  row.append(grid,del);rows.append(row);controls();invalidate();}
 add.onclick=append;section.append(add);for(let i=0;i<t.min_rows;i++)append();return section;
}
function invalidate(){if(saved)return;$('output').replaceChildren();}
function render(){active=defs.find(d=>d.id===$('definition').value);$('fields').replaceChildren();$('tables').replaceChildren();
 if(!active)return;for(const f of active.campos)$('fields').append(field(f));for(const t of active.tablas)$('tables').append(table(t));invalidate();}
function read(root){return Object.fromEntries([...root.querySelectorAll('[data-field]')].map(i=>[i.dataset.field,i.value.trim()]));}
function input(){return {definicion_id:active.id,entrada:{campos:read($('fields')),tablas:Object.fromEntries([...$('tables').querySelectorAll('[data-table]')].map(t=>[t.dataset.table,[...t.querySelectorAll('[data-row]')].map(read)]))}};}
function show(v){$('output').replaceChildren(el('h2','h3','Resultados preliminares'));
 for(const [k,n] of Object.entries(v.resultados))$('output').append(el('p','mb-1',k.replace('_',' ')+' : '+Number(n).toLocaleString('es-CL',{maximumFractionDigits:6})+' %'));
 $('output').append(el('p','text-secondary small','No constituye un resultado normativo aprobado.'));}
function lock(on){busy=on;$('calculate').disabled=on||saved;$('save').disabled=on||saved;$('reset').disabled=on;}
function frozen(on){for(const i of $('capture').querySelectorAll('input,select,button'))if(!['reset','save','calculate'].includes(i.id))i.disabled=on;}
$('capture').addEventListener('input',invalidate);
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
(async()=>{try{const s=await api('/session',{});if(!s.autenticado||s.rol!=='administrador')throw Error('Acceso de administrador de pruebas requerido');csrf=s.csrf;
 const v=await api('/ensayos-tecnicos/definiciones');defs=v.definiciones;for(const d of defs){const o=el('option','',d.nombre);o.value=d.id;$('definition').append(o);}
 $('saveSection').hidden=!v.guardado_habilitado;$('workspace').hidden=false;const d=new Date();$('date').value=[d.getFullYear(),String(d.getMonth()+1).padStart(2,'0'),String(d.getDate()).padStart(2,'0')].join('-');render();
 }catch(e){notice(e.message+' — ingresa desde el sistema existente.');}})();
})();