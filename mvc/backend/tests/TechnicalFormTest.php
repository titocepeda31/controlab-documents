<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Core/TechnicalForm.php';
use Demo\Core\TechnicalForm;
function check(bool $ok,string $name): void {if(!$ok)throw new RuntimeException($name);}
function reject(callable $fn): void {try{$fn();}catch(InvalidArgumentException){return;}throw new RuntimeException('Se aceptó entrada inválida');}
$id=TechnicalForm::ID;
$row=['masa_humeda'=>'120,0','masa_seca'=>110,'tara'=>10];
$input=['campos'=>['observaciones'=>'Prueba ficticia'],'tablas'=>['lecturas'=>[$row,$row]]];
$p=TechnicalForm::calculate($id,$input);
check($p['resultados']['humedad_1']===10.0,'humedad');
check($p['resultados']['humedad_2']===10.0,'repetición');
check($p['version_payload']===2&&$p['norma']===null,'versión piloto');
check($p['mediciones']['tablas']['lecturas'][0]['masa_humeda']===120.0,'normalización');
foreach([
 ['masa_humeda'=>100,'masa_seca'=>110,'tara'=>10],
 ['masa_humeda'=>120,'masa_seca'=>10,'tara'=>10],
 ['masa_humeda'=>'1e2','masa_seca'=>90,'tara'=>10],
 ['masa_humeda'=>120,'masa_seca'=>110,'tara'=>-1],
 ['masa_humeda'=>120,'masa_seca'=>110,'tara'=>10,'extra'=>1],
 ['masa_humeda'=>120,'masa_seca'=>110]
] as $bad)reject(fn()=>TechnicalForm::calculate($id,['tablas'=>['lecturas'=>[$bad]]]));
reject(fn()=>TechnicalForm::calculate($id,['tablas'=>['lecturas'=>[]]]));
reject(fn()=>TechnicalForm::calculate($id,['tablas'=>['lecturas'=>array_fill(0,21,$row)]]));
reject(fn()=>TechnicalForm::calculate('desconocido',$input));
reject(fn()=>TechnicalForm::calculate($id,$input+['resultados'=>['humedad_1'=>999]]));
echo "OK motor técnico piloto\n";
