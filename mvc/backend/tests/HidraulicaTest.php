<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Core/TechnicalForm.php';
use Demo\Core\TechnicalForm;
function hydroCheck(bool $ok,string $m):void{if(!$ok)throw new RuntimeException($m);}
function hydroInput(string $code):array{
 $c=['ot_id'=>1,'material_id'=>1,'codigo'=>$code.'-CI','fecha'=>'2026-12-02','ubicacion'=>'Ficticia','sector'=>'Norte','horizonte'=>'E1','profundidad_cm'=>60,'utm'=>'Ficticias CI','napa'=>'no_detectada','ejecutor'=>'CI','equipo'=>'CI'];
 if($code==='S17'){
 $c+=['tmax_mm'=>50,'diam_sup_1'=>600,'diam_sup_2'=>600,'diam_inf_1'=>600,'diam_inf_2'=>600,'alto_1'=>600,'alto_2'=>600,'alto_3'=>600,'alto_centro'=>600,'saturacion_h'=>3,'nivel_saturacion_mm'=>550,'estado'=>'medido'];
 $r=[];for($i=0;$i<=5;$i++)$r[]=['tiempo_s'=>600*$i,'altura_mm'=>500-20*$i];
 }else{$c+=['largo_mm'=>300,'ancho_mm'=>300,'alto_mm'=>300,'preparacion'=>'CI','indice_dren'=>100,'fuente_curva'=>'Ejemplo ficticio'];$r=[['inicio_mm'=>150,'fin_mm'=>125,'tiempo_s'=>300],['inicio_mm'=>150,'fin_mm'=>125,'tiempo_s'=>360]];}
 return ['campos'=>$c,'tablas'=>['lecturas'=>$r]];
}
(static function():void{
 $i=hydroInput('S17');$r=TechnicalForm::waterResult('S17',$i);
 hydroCheck(abs($r['resultados']['kfs_mm_h']-180*log(2600/2200))<1e-8,'Kfs');
 $i['campos']['saturacion_h']=1;hydroCheck(TechnicalForm::waterResult('S17',$i)['resultados']['kfs_mm_h']===null,'saturación insuficiente');
 $i=hydroInput('S17');$i['campos']['estado']='sin_lectura_rapido';$i['campos']['motivo']='CI';$i['tablas']['lecturas']=[];hydroCheck(TechnicalForm::waterResult('S17',$i)['resultados']['kfs_mm_h']===null,'sin lectura');
 $a=hydroInput('S35');$v=TechnicalForm::waterResult('S35',$a);hydroCheck($v['resultados']['tiempo_medio_min']===5.5&&$v['resultados']['indice_dren_declarado_l_m2_dia']===100.0,'absorción');
 $a['campos']['fuente_curva']=null;try{TechnicalForm::waterResult('S35',$a);throw new LogicException('Fuente omitida');}catch(InvalidArgumentException){}
 echo "OK hidráulica: Porchet, saturación, sin lectura e índice declarado\n";
})();
