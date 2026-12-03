<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Core/TechnicalForm.php';
use Demo\Core\TechnicalForm;
function ccCheck(bool $ok,string $msg):void{if(!$ok)throw new RuntimeException($msg);}
function curve(array $p):array{return array_map(fn($d,$v)=>['tamiz_mm'=>$d,'pasa_pct'=>$v],[80,5,2,.5,.08],$p);}
$v=TechnicalForm::classify(curve([100,90,85,70,60]),45,20);
ccCheck($v['uscs']==='CL'&&$v['aashto']==='A-7-6'&&$v['indice_grupo']===12,'arcilla');
$v=TechnicalForm::classify(curve([100,90,80,70,60]),55,48);
ccCheck($v['uscs']==='MH'&&$v['aashto']==='A-5','limo');
$v=TechnicalForm::classify(curve([100,60,48,30,12]),40,20.5);
ccCheck($v['uscs']===null&&$v['aashto']==='A-2-6','D10 no medido');
$v=TechnicalForm::classify(curve([100,40,25,12,2]),25,20);
ccCheck($v['cu']!==null&&$v['uscs']!==null&&$v['aashto']==='A-1-a','grava limpia');
try{TechnicalForm::classify(curve([100,90,10,70,60]),45,20);throw new LogicException('Curva inválida aceptada');}catch(InvalidArgumentException){}
echo "OK clasificación preliminar, límites y ausencia de D10\n";
