<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Core/TechnicalForm.php';
use Demo\Core\TechnicalForm;
function attCheck(bool $ok,string $name): void {if(!$ok)throw new RuntimeException($name);}
function attReject(callable $fn): void {try{$fn();}catch(InvalidArgumentException){return;}throw new RuntimeException('Se aceptó entrada inválida');}
function attInput(bool $ll): array {
    $fields=['estado_determinacion'=>'determinado','ejecutor'=>'Ficticio','balanza'=>'B1','horno'=>'H1','masa_bajo_05'=>500,'masa_porcion'=>$ll?160:40,'curado_h'=>24];
    $fields+=$ll?['casagrande'=>'C1','accionamiento'=>'manual','acanalador'=>'ASTM','ajuste'=>'regresion']:['patron'=>'P1','ll_estado'=>'determinado','ll_declarado'=>40,'ll_fuente'=>'Registro ficticio LL de la misma muestra'];
    $rows=[];foreach($ll?[15,20,25,30,40]:[0,1,2] as $i=>$n){
        $w=$ll?40-20*log10($n/25):20+$i*.5;
        $r=['capsula'=>'C'.($i+1),'masa_humeda'=>20+10*$w/100,'masa_seca'=>20,'tara'=>10];
        if($ll)$r['golpes']=$n;
        $rows[]=$r;
    }
    return ['campos'=>$fields,'tablas'=>['lecturas'=>$rows]];
}
(static function(): void {
$l=attInput(true);$r=TechnicalForm::calculate(TechnicalForm::LL,$l);
attCheck(abs($r['resultados']['ll']-40)<=.1&&count($r['determinaciones'])===5,'LL a 25 golpes');
$p=attInput(false);$r=TechnicalForm::calculate(TechnicalForm::LP,$p);
attCheck($r['resultados']['lp']===20.5&&$r['resultados']['ip']===19.5,'LP e IP');
$bad=$p;$bad['tablas']['lecturas'][2]['masa_humeda']=23; $r=TechnicalForm::calculate(TechnicalForm::LP,$bad);
attCheck($r['requiere_repeticion']&&$r['resultados']['lp']===null&&$r['resultados']['ip']===null,'repetición no produce IP');
$bad=$l;$bad['tablas']['lecturas'][0]['golpes']=15.5;attReject(fn()=>TechnicalForm::calculate(TechnicalForm::LL,$bad));
$bad=$l;$bad['tablas']['lecturas']=array_slice($bad['tablas']['lecturas'],0,4);attReject(fn()=>TechnicalForm::calculate(TechnicalForm::LL,$bad));
$bad=$l;$bad['tablas']['lecturas'][4]['golpes']=20;$bad['tablas']['lecturas'][3]['golpes']=20;attReject(fn()=>TechnicalForm::calculate(TechnicalForm::LL,$bad));
$bad=$p;$bad['campos']['ll_declarado']=10;attCheck(TechnicalForm::calculate(TechnicalForm::LP,$bad)['resultados']['ip']==='NP','diferencia negativa');
$bad=$p;$bad['campos']['estado_determinacion']='impracticable';$bad['campos']['observaciones']='No se puede formar cilindro';$bad['tablas']['lecturas']=[];
attCheck(TechnicalForm::calculate(TechnicalForm::LP,$bad)['resultados']['ip']==='NP','impracticable');
$bad['campos']['observaciones']='';attReject(fn()=>TechnicalForm::calculate(TechnicalForm::LP,$bad));
$bad=$p;$bad['campos']['ll_estado']='no_informado';$bad['campos']['ll_declarado']=null;$bad['campos']['ll_fuente']=null;
attCheck(TechnicalForm::calculate(TechnicalForm::LP,$bad)['resultados']['ip']===null,'LL no informado, IP pendiente');
$bad=$l;$bad['campos']['ajuste']='interpolacion_local';$bad['campos']['motivo_ajuste']='Curva no lineal ficticia';attCheck(TechnicalForm::calculate(TechnicalForm::LL,$bad)['resultados']['ll']===40.0,'ajuste local');
echo "OK Atterberg: LL, LP, IP, NP, repetición y validaciones\n";
})();
