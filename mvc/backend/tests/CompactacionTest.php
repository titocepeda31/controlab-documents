<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Core/TechnicalForm.php';
use Demo\Core\TechnicalForm;
function compCheck(bool $ok,string $msg):void{if(!$ok)throw new RuntimeException($msg);}
function compReject(callable $fn):void{try{$fn();}catch(InvalidArgumentException){return;}throw new LogicException('Entrada inválida aceptada');}
function compInput(string $id):array{
    $proctor=in_array($id,[TechnicalForm::PN,TechnicalForm::PM],true);$normal=$id===TechnicalForm::PN;$max=$id===TechnicalForm::DMAX;
    $f=['ejecutor'=>'CI','molde'=>'M1','calibracion'=>'CAL-01','balanza'=>'B1','horno'=>'H1','volumen_cm3'=>$proctor?944:2800,'tara_molde_g'=>3000,'masa_preparada_g'=>$proctor?15000:10000];
    $rows=[];
    if($proctor){
        $f+=['metodo'=>'A','pison'=>'P1','masa_pison_g'=>$normal?2500:4500,'caida_mm'=>$normal?305:460,'capas'=>$normal?3:5,'golpes'=>25,'retenido_corte_pct'=>0,'tratamiento_gruesos'=>'sin_retenido'];
        foreach([6,8,10,12,14] as $i=>$w){
            $d=2000-12*($w-10)**2;$r=['molde_humedo_g'=>3000+$d*(1+$w/100)*944/1000,'curado_h'=>24];
            foreach([1,2] as $j)$r+=['capsula_'.$j=>'C'.$i.$j,'humeda_'.$j=>110+$w,'seca_'.$j=>110,'tara_'.$j=>10];
            $rows[]=$r;
        }
    }else{
        $f+=['tamano_nominal_mm'=>'20','molde_nominal_l'=>'2.8','finos_0075_pct'=>4,'ip'=>2,'antecedente_suelo'=>'CI','suelo_aplicable'=>'confirmado'];
        if(!$max){$f+=['llenado'=>'poruna','consistencia'=>'confirmada'];foreach([4200,4228,4256] as $m)$rows[]=['molde_seco_g'=>3000+$m];}
        else{$f+=['condicion'=>'seco','mesa'=>'V1','calibre'=>'C1','area_cm2'=>200,'li_mm'=>20,'seleccion_metodo'=>'Comparación ficticia','comparacion'=>'confirmada'];
            foreach([5160,5184,5208] as $m)$rows[]=['masa_seca_g'=>$m,'lf_1_mm'=>10,'lf_2_mm'=>10,'frecuencia_hz'=>'50','amplitud_mm'=>.48,'vibracion_min'=>10];
        }
    }return ['campos'=>$f,'tablas'=>['lecturas'=>$rows]];
}
(static function():void{
    foreach([TechnicalForm::PN,TechnicalForm::PM] as $id){
        $i=compInput($id);$v=TechnicalForm::calculate($id,$i);
        compCheck(abs($v['resultados']['dmcs']-2000)<1e-8&&abs($v['resultados']['ho']-10)<1e-8,'pico Proctor');
        compCheck(count($v['compactacion'])===5&&!$v['requiere_repeticion'],'cinco determinaciones');
        $bad=$i;$bad['campos']['golpes']=56;compReject(fn()=>TechnicalForm::calculate($id,$bad));
        $bad=$i;$bad['tablas']['lecturas'][1]['seca_1']=10;compReject(fn()=>TechnicalForm::calculate($id,$bad));
        $bad=$i;foreach($bad['tablas']['lecturas'] as $j=>&$r)$r['molde_humedo_g']=3000+((1600+$j*100)*(1+(6+2*$j)/100)*944/1000);unset($r);
        compCheck(TechnicalForm::calculate($id,$bad)['resultados']['dmcs']===null,'no extrapolar máximo');
    }
    $min=TechnicalForm::calculate(TechnicalForm::DMIN,compInput(TechnicalForm::DMIN));
    $max=TechnicalForm::calculate(TechnicalForm::DMAX,compInput(TechnicalForm::DMAX));
    compCheck($min['resultados']['dmin']===1500.0,'mínimo');
    compCheck($max['resultados']['dmax']===2000.0,'máximo');
    $bad=compInput(TechnicalForm::DMAX);$bad['tablas']['lecturas'][0]['masa_seca_g']=4500;
    compCheck(TechnicalForm::calculate(TechnicalForm::DMAX,$bad)['resultados']['dmax']===null,'repetición 2%');
    $bad=compInput(TechnicalForm::DMIN);$bad['campos']['finos_0075_pct']=16;compReject(fn()=>TechnicalForm::calculate(TechnicalForm::DMIN,$bad));
    $dr=TechnicalForm::relativeDensity(1500,2000,1800);
    compCheck(abs($dr['densidad_relativa_pct']-66.6666666667)<1e-6,'DR');
    compCheck(TechnicalForm::relativeDensity(1500,2000,2100)['densidad_relativa_pct']>100,'no recortar');
    compReject(fn()=>TechnicalForm::relativeDensity(1500,1500,1500));
    echo "OK Proctor, densidades extremas y densidad relativa piloto\n";
})();
