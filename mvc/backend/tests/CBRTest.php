<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Core/TechnicalForm.php';
use Demo\Core\TechnicalForm;
function cbrCheck(bool $ok,string $msg):void{if(!$ok)throw new RuntimeException($msg);}
function cbrReject(callable $fn):void{try{$fn();}catch(InvalidArgumentException){return;}throw new LogicException('Entrada CBR inválida aceptada');}
function cbrInput(?int $id=null):array{
    $f=['proctor_id'=>$id,'energia'=>'modificado','metodo'=>'B','dmcs'=>2000,'ho'=>10,'objetivo_pct'=>95,'grupo'=>'A-1-a','grupo_fuente'=>'CI','ejecutor'=>'CI','prensa'=>'P','calibracion'=>'C','balanza'=>'B','horno'=>'H','pison'=>'P','diametro_piston_mm'=>49.6,'sobrecarga_fuente'=>'CI','capacidad_n'=>50000];
    $rows=[];$area=M_PI*49.6**2/4;
    foreach([1800,1900,2000] as $i=>$d){
        $r=['probeta'=>'P'.($i+1),'molde'=>'M'.($i+1),'volumen_cm3'=>2116,'tara_g'=>3000,'masa_compactada_g'=>3000+$d*2116/1000*1.1,
            'masa_inmersa_g'=>3000+$d*2116/1000*1.15,'capas'=>5,'golpes'=>[10,25,56][$i],'curado_h'=>24,'sobrecarga_kg'=>4.54,'inmersion_h'=>96,'drenaje_min'=>15,
            'exp_ini_mm'=>0,'exp_fin_mm'=>1.164,'sentido_expansion'=>'creciente','asiento_n'=>10,'velocidad_mm_min'=>1.27,'origen_mm'=>0];
        foreach(['antes','despues'] as $k)$r+=[$k.'_humeda'=>650,$k.'_seca'=>600,$k.'_tara'=>100];
        $r+=['final_humeda'=>100+$d*2116/1000*1.15,'final_seca'=>100+$d*2116/1000,'final_tara'=>100];
        foreach([0.64,1.27,1.91,2.54,3.18,3.81,4.45,5.08,7.62,10.16,12.7] as $j=>$depth)$r['carga_'.($j+1)]=$area*(2.06+2.06*$i)*$depth/5.08;
        $rows[]=$r;
    }return ['campos'=>$f,'tablas'=>['lecturas'=>$rows]];
}
(static function():void{
    $i=cbrInput();$v=TechnicalForm::calculate(TechnicalForm::CBR,$i);
    cbrCheck(!$v['requiere_repeticion']&&abs($v['resultados']['cbr_objetivo']-39.8)<.11,'CBR al 95%');
    cbrCheck(abs($v['probetas_cbr'][0]['expansion_pct']-1)<1e-8,'expansión 1%');
    $bad=$i;$bad['tablas']['lecturas'][0]['inmersion_h']=24;cbrReject(fn()=>TechnicalForm::calculate(TechnicalForm::CBR,$bad));
    $bad=$i;$bad['tablas']['lecturas'][0]['carga_1']=50001;cbrReject(fn()=>TechnicalForm::calculate(TechnicalForm::CBR,$bad));
    $bad=$i;$bad['tablas']['lecturas'][0]['origen_mm']=.5;cbrReject(fn()=>TechnicalForm::calculate(TechnicalForm::CBR,$bad));
    $bad=$i;$bad['campos']['grupo']='A-4';$r=TechnicalForm::calculate(TechnicalForm::CBR,$bad);cbrCheck($r['requiere_repeticion']&&$r['resultados']['cbr_objetivo']===null,'requiere chequeo');
    $bad=$i;$bad['tablas']['lecturas'][2]['masa_compactada_g']=3000+1950*2116/1000*1.1;$bad['campos']['objetivo_pct']=99;
    cbrCheck(TechnicalForm::calculate(TechnicalForm::CBR,$bad)['resultados']['cbr_objetivo']===null,'no extrapolar densidad');
    echo "OK CBR piloto: cargas, expansión, razones, interpolación, chequeo y límites\n";
})();
