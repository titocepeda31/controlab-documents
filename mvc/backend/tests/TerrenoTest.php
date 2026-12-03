<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Core/TechnicalForm.php';
use Demo\Core\TechnicalForm;
function fieldCheck(bool $ok,string $msg):void{if(!$ok)throw new RuntimeException($msg);}
function fieldReject(callable $f):void{try{$f();}catch(InvalidArgumentException){return;}throw new LogicException('Entrada inválida aceptada');}
function fieldInput(int $count=14,string $method='S14'):array{
    $common=['ot_id'=>1,'material_id'=>1,'fecha'=>'2026-12-02','estructura'=>'Base','capa'=>'2','sector'=>'Norte','ejecutor'=>'CI','equipo'=>'Ficticio','calibracion'=>'CI','referencia'=>'sin_referencia'];
    $rows=[];for($i=1;$i<=$count;$i++){
        $point=['codigo'=>'C-'.$i,'ubicacion'=>'Tramo '.$i,'profundidad_cm'=>20,'capa'=>$i===14?'3':null];
        $m=$method==='S14'?['modo'=>'transmision_directa','duracion_s'=>60,'dch'=>1980,'base_humedad'=>'porcentaje_masa_seca','humedad'=>10,'registro_equipo'=>'CI','verificacion'=>'CI']:
        ['cono'=>'convencional','sobretamano'=>'confirmado','arena_inicial_g'=>6000,'arena_final_g'=>2500,'arena_cono_g'=>500,'densidad_arena_g_cm3'=>1.5,'suelo_humedo_g'=>3960,'humeda_g'=>210,'seca_g'=>200,'tara_g'=>100,'arena_lote'=>'CI','capsula'=>'CI'];
        $rows[]=['punto'=>$point,'mediciones'=>$m,'client_uuid'=>sprintf('20000000-0000-4000-8000-%012d',$i)];
    }return [$common,$rows];
}
(static function():void{
    [$c,$r]=fieldInput();$v=TechnicalForm::fieldBatch('S14',$c,$r);
    fieldCheck(count($v)===14&&$v[0]['contexto']['punto']['capa']==='2'&&$v[13]['contexto']['punto']['capa']==='3','herencia y excepción');
    fieldCheck(abs($v[0]['resultados']['dcs_kg_m3']-1800)<1e-8,'nuclear');
    $r[0]['mediciones']['base_humedad']='kg_m3_agua';$r[0]['mediciones']['humedad']=180;fieldCheck(abs(TechnicalForm::fieldBatch('S14',$c,$r)[0]['resultados']['dcs_kg_m3']-1800)<1e-8,'humedad volumétrica');
    $r[1]['punto']['codigo']=$r[0]['punto']['codigo'];fieldReject(fn()=>TechnicalForm::fieldBatch('S14',$c,$r));
    [$c,$r]=fieldInput(1,'S15');$v=TechnicalForm::fieldBatch('S15',$c,$r)[0];fieldCheck(abs($v['resultados']['dcs_kg_m3']-1800)<1e-8&&abs($v['resultados']['volumen_perforacion_cm3']-2000)<1e-8,'cono');
    $r[0]['mediciones']['arena_final_g']=6000;fieldReject(fn()=>TechnicalForm::fieldBatch('S15',$c,$r));
    [$c,$r]=fieldInput(2);$c['referencia']='proctor_revisado';$c['referencia_revisada_id']=10;$c['aplicabilidad']='CI';$r[1]['punto']['referencia_revisada_id']=11;$r[1]['punto']['aplicabilidad']='CI excepción';
    $v=TechnicalForm::fieldBatch('S14',$c,$r);fieldCheck($v[0]['contexto']['punto']['referencia_revisada_id']===10.0&&$v[1]['contexto']['punto']['referencia_revisada_id']===11.0,'referencia por punto');
    $r[1]['punto']['aplicabilidad']=null;fieldReject(fn()=>TechnicalForm::fieldBatch('S14',$c,$r));
    [$c,$r]=fieldInput(1);$v=TechnicalForm::fieldBatch('S14',$c,$r);fieldCheck(!array_key_exists('referencia_revisada_id',$v[0]['contexto']['punto']),'compatibilidad payload anterior');
    echo "OK terreno: lote 14, herencia, nuclear, cono y validaciones\n";
})();
