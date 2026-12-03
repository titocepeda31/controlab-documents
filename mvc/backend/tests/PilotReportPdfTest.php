<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Core/PilotReportPdf.php';
use Demo\Core\PilotReportPdf;
$h=['ot_id'=>1,'numero_ot'=>'OT-FICTICIA','cliente_ot'=>'Cliente ficticio','empresa_actual'=>'Empresa ficticia','obra_ot'=>'Obra ficticia','direccion_ot'=>'Dirección de prueba','comuna_ot'=>'Talca'];
$controls=[];for($i=1;$i<=14;$i++)$controls[]=['codigo'=>'C-'.$i,'fecha'=>'2026-12-03','resultado_id'=>$i,'version'=>1,'revision'=>['evento_id'=>$i],'contexto'=>['punto'=>['profundidad_cm'=>15,'estructura'=>'Relleno','capa'=>'2','ubicacion'=>'Sector A'],'material'=>['identificacion'=>'MAT-A','tipo'=>'Granular','procedencia'=>'Empréstito'],'comunes'=>['ejecutor'=>'Ejecutor CI']],'resultados'=>['dch_kg_m3'=>1980,'dcs_kg_m3'=>1800,'humedad_pct'=>10,'compactacion_pct'=>90],'referencia'=>['origen'=>'propio','id'=>1,'valores'=>['dmcs_kg_m3'=>2000],'fuentes'=>[['resultado_id'=>111,'version'=>1]]]];
$pages=[];foreach(array_chunk($controls,6) as $rows)$pages[]=['encabezado'=>$h,'seccion'=>'densidades','metodo'=>'S14','controles'=>$rows];
$report=['emision_oficial'=>false,'paginas'=>$pages,'generado_utc'=>'2026-12-03 10:00:00'];
$pdf=PilotReportPdf::render($report);
if(!str_contains($pdf,'/Count 3 ')||!str_starts_with($pdf,'%PDF-1.4'))throw new RuntimeException('Paginación de 14 densidades');
$path=$argv[1]??sys_get_temp_dir().'/controlab-pdf-ci.pdf';file_put_contents($path,$pdf);
if(substr_count($pdf,bin2hex(iconv('UTF-8','Windows-1252','FIN DEL INFORME PRELIMINAR - NO VÁLIDO')))!==1)throw new RuntimeException('FIN debe aparecer una sola vez');
$long=$report;$long['paginas'][0]['controles'][0]['contexto']['punto']['ubicacion']=str_repeat('Ubicación extensa de prueba. ',100);
if(!preg_match('~/Count (\d+) ~',PilotReportPdf::render($long),$m)||(int)$m[1]<=3)throw new RuntimeException('Texto extenso debe continuar en nueva página');
$bad=$report;$bad['emision_oficial']=true;try{PilotReportPdf::render($bad);throw new LogicException('Emisión oficial permitida');}catch(InvalidArgumentException){}
$bad=$report;$bad['paginas'][0]['encabezado']['cliente_ot']='Texto 漢';try{PilotReportPdf::render($bad);throw new LogicException('Carácter perdido silenciosamente');}catch(InvalidArgumentException){}
echo "OK PDF: 14 controles, páginas físicas, FIN único, texto largo, emisión bloqueada\n";
