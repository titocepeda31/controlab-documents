<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Core/TechnicalForm.php';
use Demo\Core\TechnicalForm;
function extraCheck(bool $ok,string $m):void{if(!$ok)throw new RuntimeException($m);}
function extraInput(string $code):array{
 $c=['ot_id'=>1,'material_id'=>1,'codigo'=>$code.'-CI','fecha'=>'2026-12-02','ubicacion'=>'Ficticia','sector'=>'Norte','estructura'=>'Base','capa'=>'E1','profundidad_cm'=>0,'ejecutor'=>'CI','equipo'=>'CI','calibracion'=>'CI','procedimiento'=>'CI'];
 if($code==='S18'){$c+=['masa_kg'=>8,'caida_mm'=>575,'cono_mm'=>20,'angulo'=>60,'sentido'=>'creciente','termino'=>'CI'];$r=[['golpes'=>0,'lectura_mm'=>10],['golpes'=>5,'lectura_mm'=>35],['golpes'=>10,'lectura_mm'=>85]];}
 elseif($code==='S36'){$c+=['tipo'=>'Instrumento ficticio','unidad'=>'kPa','escala'=>'CI','condicion'=>'CI'];$r=[['punto'=>'P1','profundidad_cm'=>10,'lectura'=>50]];}
 elseif($code==='S37'){$c+=['tipo'=>'testigo_asfaltico','muestra'=>'T1','estado'=>'apta_declarada'];$r=[['capa'=>'C1','m1_mm'=>49,'m2_mm'=>50,'m3_mm'=>51,'m4_mm'=>52,'nominal_mm'=>50]];}
 else{$c+=['filtro'=>'F1','protegido'=>'S1','fuentes'=>'CI','criterio'=>'CI'];$r=[['parametro'=>'Relación ficticia','valor'=>2,'unidad'=>'adimensional','limite'=>'CI','fuente'=>'CI','estado'=>'pendiente']];}
 return ['campos'=>$c,'tablas'=>['lecturas'=>$r]];
}
(static function():void{
 $i=extraInput('S18');$r=TechnicalForm::waterResult('S18',$i);
 extraCheck($r['serie'][1]['indice_mm_golpe']===5.0&&$r['serie'][2]['indice_mm_golpe']===10.0&&$r['resultados']['indice_global_mm_golpe']===7.5,'DCP');
 $i['tablas']['lecturas'][1]['golpes']=0;try{TechnicalForm::waterResult('S18',$i);throw new LogicException('Golpes no válidos');}catch(InvalidArgumentException){}
 $i=extraInput('S37');extraCheck(TechnicalForm::waterResult('S37',$i)['serie'][0]['promedio_mm']===50.5,'espesor');
 $i['campos']['estado']='deteriorada';extraCheck(TechnicalForm::waterResult('S37',$i)['serie'][0]['promedio_mm']===null,'muestra deteriorada');
 $r=TechnicalForm::waterResult('S36',extraInput('S36'));extraCheck(count($r['resultados'])===1,'solo lecturas instrumento');
 $r=TechnicalForm::waterResult('S38',extraInput('S38'));extraCheck($r['resultados']['evaluacion_automatica']===null,'filtro no automático');
 echo "OK complementarios: cono dinámico, penetrómetro, espesor y filtro\n";
})();
