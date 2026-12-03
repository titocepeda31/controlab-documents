<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Core/TechnicalForm.php';
use Demo\Core\TechnicalForm;
function exCheck(bool $ok,string $m):void{if(!$ok)throw new RuntimeException($m);}
function exReject(callable $fn):void{try{$fn();}catch(InvalidArgumentException){return;}throw new LogicException('Entrada inválida aceptada');}
function exInput():array{
    return ['campos'=>['ot_id'=>1,'codigo'=>'CAL-01','fecha'=>'2026-12-02','ubicacion'=>'Sector ficticio','sector'=>'Norte','profundidad_m'=>2.1,'ejecutor'=>'CI','responsable'=>'CI','motivo_termino'=>'Profundidad prevista','latitud'=>'-35.4','longitud'=>'-71.6'],
    'tablas'=>['estratos'=>[
        ['codigo'=>'E1','desde_m'=>0,'hasta_m'=>.3,'descripcion'=>'Vegetal','color'=>'Café','humedad'=>'humedo'],
        ['codigo'=>'E2','desde_m'=>.3,'hasta_m'=>1.2,'descripcion'=>'Arena limosa','color'=>'Café claro','humedad'=>'humedo'],
        ['codigo'=>'E3','desde_m'=>1.2,'hasta_m'=>2.1,'descripcion'=>'Grava arenosa','color'=>'Gris','humedad'=>'mojado']],
    'muestras'=>[['codigo'=>'M-CI','estrato'=>'E2','desde_m'=>.6,'hasta_m'=>.8,'tipo'=>'alterada','muestra_id'=>1],
        ['codigo'=>'M-CI-2','estrato'=>'E3','desde_m'=>1.5,'hasta_m'=>1.7,'tipo'=>'alterada','muestra_id'=>2]],
    'napa'=>[['fecha'=>'2026-12-02','estado'=>'observada','profundidad_m'=>1.8],['fecha'=>'2026-12-03','estado'=>'no_observada_hasta_fondo']]]];
}
(static function():void{
    $i=exInput();$v=TechnicalForm::exploration($i);exCheck(count($v['perfil'])===3&&abs($v['perfil'][1]['espesor_m']-.9)<1e-8,'perfil y espesor');
    $bad=$i;$bad['tablas']['estratos'][1]['desde_m']=.4;exReject(fn()=>TechnicalForm::exploration($bad));
    $bad=$i;$bad['tablas']['muestras'][0]['hasta_m']=1.3;exReject(fn()=>TechnicalForm::exploration($bad));
    $bad=$i;$bad['tablas']['napa'][1]['profundidad_m']=1;exReject(fn()=>TechnicalForm::exploration($bad));
    $bad=$i;$bad['campos']['latitud']='-91';exReject(fn()=>TechnicalForm::exploration($bad));
    $bad=$i;$bad['tablas']['muestras']=[];exCheck(TechnicalForm::exploration($bad)['mediciones']['tablas']['muestras']===[],'sin muestreo');
    echo "OK exploración: estratos, muestras, napa, coordenadas y validaciones\n";
})();
