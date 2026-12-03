<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Core/TechnicalForm.php';
use Demo\Core\TechnicalForm;
function externalInput():array{
 return ['material_id'=>1,'metodo'=>'proctor','laboratorio'=>'Laboratorio ficticio','informe'=>'CI-EXT','version_documento'=>'1','fecha_informe'=>'2026-12-01','muestra'=>'Muestra ficticia','procedencia'=>'Material ficticio','norma_declarada'=>'Método ficticio','acreditacion_declarada'=>'No informada','documento'=>'Original ficticio página 1','aplicabilidad'=>'CI','unidad'=>'g_cm3','energia'=>'modificado','dmcs'=>'2,1','ho_pct'=>8.5];
}
function externalCheck(bool $ok,string $msg):void{if(!$ok)throw new RuntimeException($msg);}
function externalReject(callable $f):void{try{$f();}catch(InvalidArgumentException){return;}throw new LogicException('Entrada externa inválida aceptada');}
(static function():void{
 $i=externalInput();$v=TechnicalForm::externalReferenceData($i);externalCheck($v['valores']['dmcs_kg_m3']===2100.0&&$v['documento_original']['dmcs']===2.1,'conversión y original');
 $i['dmcs']=2100;externalReject(fn()=>TechnicalForm::externalReferenceData($i));
 $i=externalInput();$i['dmin']=1.5;externalReject(fn()=>TechnicalForm::externalReferenceData($i));
 $i=externalInput();$i['metodo']='relativa';unset($i['energia'],$i['dmcs'],$i['ho_pct']);$i['dmin']=1.5;$i['dmax']=2;
 externalCheck(TechnicalForm::externalReferenceData($i)['valores']['dmin_kg_m3']===1500.0,'extremos');
 $i['dmax']=1;externalReject(fn()=>TechnicalForm::externalReferenceData($i));
 echo "OK referencias externas: unidades, datos originales y métodos\n";
})();
