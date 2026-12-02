<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Core/TechnicalForm.php';
use Demo\Core\TechnicalForm;
function granCheck(bool $ok,string $name): void {if(!$ok)throw new RuntimeException($name);}
function granReject(callable $fn): void {try{$fn();}catch(InvalidArgumentException){return;}throw new RuntimeException('Se aceptó entrada inválida');}
function granInput(): array {
    return ['campos'=>['corte_mm'=>'25','a'=>10000,'b'=>0,'z'=>10000,'c'=>6000,'d'=>4000,'d_lavado'=>4000,'c_cuarteo'=>1000,'c_lavado'=>800,'fondo_grueso'=>0,'fondo_fino'=>0,'balanza'=>'B-01','horno'=>'H-01','tamices'=>'T-01','temperatura'=>110,'ejecutor'=>'Ficticio'],
    'tablas'=>['gruesos'=>array_map(fn($s,$m)=>['tamiz_mm'=>$s,'retenido_g'=>$m],[80,63,50,40,25,20,10,5],[0,0,0,0,0,1000,1500,1500]),
    'finos'=>array_map(fn($s,$m)=>['tamiz_mm'=>$s,'retenido_g'=>$m],[2,.5,.08],[200,300,300])]];
}
$id=TechnicalForm::GRAN;$i=granInput();$v=TechnicalForm::calculate($id,$i);
granCheck(abs($v['resultados']['pasa_5']-60)<1e-9,'Pasa 5');
granCheck(abs($v['resultados']['pasa_008']-12)<1e-9,'Pasa 0.08 ponderado');
granCheck($v['requiere_repeticion']===false&&$v['norma']===null,'sin alertas, no oficial');
granCheck($v['curva'][0]['tamiz_mm']===25.0&&$v['curva'][0]['pasa_redondeado']===100.0,'inicio curva');
$bad=$i;$bad['tablas']['gruesos'][0]['tamiz_mm']=63;granReject(fn()=>TechnicalForm::calculate($id,$bad));
$bad=$i;$bad['campos']['z']=9999;granReject(fn()=>TechnicalForm::calculate($id,$bad));
$bad=$i;$bad['campos']['c_cuarteo']=0;granReject(fn()=>TechnicalForm::calculate($id,$bad));
$bad=$i;$bad['tablas']['gruesos'][4]['retenido_g']=1;granReject(fn()=>TechnicalForm::calculate($id,$bad));
$bad=$i;$bad['tablas']['gruesos'][5]['retenido_g']=979;granCheck(TechnicalForm::calculate($id,$bad)['requiere_repeticion'],'pérdida gruesa >0.5%');
$bad=$i;$bad['tablas']['finos'][0]['retenido_g']=175;granCheck(TechnicalForm::calculate($id,$bad)['requiere_repeticion'],'pérdida fina >3%');
echo "OK granulometría piloto: ponderación, curva, balance y alertas\n";
