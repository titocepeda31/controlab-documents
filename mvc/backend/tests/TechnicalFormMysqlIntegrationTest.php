<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Core/Database.php';
require_once __DIR__.'/../src/Core/ReportCrypto.php';
require_once __DIR__.'/../src/Core/TechnicalForm.php';
require_once __DIR__.'/../src/Models/TechnicalFormRecord.php';
use Demo\Core\Database;
use Demo\Core\TechnicalForm;
use Demo\Models\TechnicalFormRecord;

function verify(bool $ok,string $label): void {if(!$ok)throw new RuntimeException($label);}
$name=getenv('TEST_DB_NAME');
if($name!=='controlab_technical_test')throw new RuntimeException('Solo base aislada controlab_technical_test');
$db=new Database(['db_host'=>getenv('TEST_DB_HOST'),'db_name'=>$name,'db_user'=>getenv('TEST_DB_USER'),'db_pass'=>getenv('TEST_DB_PASS'),'data_encryption_key'=>base64_encode(random_bytes(32))]);
$p=$db->connection();
// Solo dependencias mínimas del núcleo; ejecutar las migraciones originales en una BD efímera.
$p->exec("CREATE TABLE obras(id BIGINT UNSIGNED PRIMARY KEY) ENGINE=InnoDB");
$p->exec("CREATE TABLE ot_ordenes(id BIGINT UNSIGNED PRIMARY KEY) ENGINE=InnoDB");
$p->exec("CREATE TABLE catalogo_servicios(id BIGINT UNSIGNED PRIMARY KEY) ENGINE=InnoDB");
$p->exec(file_get_contents(__DIR__.'/../../database/vincular_servicios_ensayos.sql'));
$p->exec(file_get_contents(__DIR__.'/../../database/crear_nucleo_laboratorio.sql'));
$p->exec(file_get_contents(__DIR__.'/../../database/crear_envios_formularios_tecnicos.sql'));
$p->exec("INSERT INTO obras VALUES(1)");
$p->exec("INSERT INTO lab_materiales(id,obra_id,nombre,creado_por) VALUES(1,1,'Material ficticio',1)");
$p->exec("INSERT INTO lab_muestras(id,material_id,codigo,fecha,creado_por) VALUES(1,1,'M-CI','2026-12-02',1)");
$model=new TechnicalFormRecord($db);
$uuid='10000000-0000-4000-8000-000000000001';
$input=['campos'=>['observaciones'=>'CI'],'tablas'=>['lecturas'=>[['masa_humeda'=>120,'masa_seca'=>110,'tara'=>10]]]];
$first=$model->save(1,'2026-12-02',$uuid,1,TechnicalForm::ID,$input);
verify($first['repetido']===false,'primera escritura');
$again=$model->save(1,'2026-12-02',$uuid,1,TechnicalForm::ID,$input);
verify($again['repetido']===true&&$again['id']===$first['id'],'reintento idempotente');
try{$model->save(1,'2026-12-01',$uuid,1,TechnicalForm::ID,$input);throw new LogicException('Conflicto no detectado');}catch(RuntimeException $e){verify($e->getCode()===409,'conflicto de UUID');}
$row=$p->query('SELECT * FROM lab_resultados')->fetch();
verify($row['estado']==='borrador'&&(int)$row['version']===1,'estado inicial');
verify(str_starts_with($row['datos'],'enc:v1:'),'cifrado');
$payload=json_decode($db->reportCrypto()->decryptBytes((int)$row['id'],$row['datos'],'lab_resultado'),true,512,JSON_THROW_ON_ERROR);
verify($payload['version_payload']===2&&(float)$payload['resultados']['humedad_1']===10.0,'recarga y cálculo');
verify((int)$p->query('SELECT COUNT(*) FROM lab_ejecuciones')->fetchColumn()===1,'sin duplicado');
try{$model->save(999,'2026-12-02','10000000-0000-4000-8000-000000000002',1,TechnicalForm::ID,$input);throw new LogicException('Muestra inexistente aceptada');}catch(InvalidArgumentException){}
verify((int)$p->query('SELECT COUNT(*) FROM lab_form_envios')->fetchColumn()===1,'rollback de envío inválido');
require_once __DIR__.'/GranulometriaTest.php';
$g=$model->save(1,'2026-12-02','10000000-0000-4000-8000-000000000003',1,TechnicalForm::GRAN,granInput());
$q=$p->prepare('SELECT e.ensayo_codigo,r.datos FROM lab_resultados r JOIN lab_ejecuciones e ON e.id=r.ejecucion_id WHERE r.id=?');$q->execute([$g['id']]);$row=$q->fetch();
verify($row['ensayo_codigo']==='S01','código S01');
$gData=json_decode($db->reportCrypto()->decryptBytes($g['id'],$row['datos'],'lab_resultado'),true,512,JSON_THROW_ON_ERROR);
verify(abs($gData['resultados']['pasa_008']-12)<1e-9&&count($gData['curva'])===7,'granulometría persistida');
require_once __DIR__.'/AtterbergTest.php';
foreach([[TechnicalForm::LL,'S03',true,'10000000-0000-4000-8000-000000000004','ll',40],[TechnicalForm::LP,'S04',false,'10000000-0000-4000-8000-000000000005','ip',19.5]] as [$def,$code,$liquid,$uuid,$key,$expected]){
    $saved=$model->save(1,'2026-12-02',$uuid,1,$def,attInput($liquid));
    $q=$p->prepare('SELECT e.ensayo_codigo,r.datos FROM lab_resultados r JOIN lab_ejecuciones e ON e.id=r.ejecucion_id WHERE r.id=?');$q->execute([$saved['id']]);$row=$q->fetch();
    verify($row['ensayo_codigo']===$code,'código Atterberg');
    $data=json_decode($db->reportCrypto()->decryptBytes($saved['id'],$row['datos'],'lab_resultado'),true,512,JSON_THROW_ON_ERROR);
    verify(abs($data['resultados'][$key]-$expected)<=.1,'resultado Atterberg recuperado');
}
$ids=['S01'=>$g['id']];
foreach(['S03','S04'] as $code){$q=$p->prepare('SELECT r.id FROM lab_resultados r JOIN lab_ejecuciones e ON e.id=r.ejecucion_id WHERE e.ensayo_codigo=?');$q->execute([$code]);$ids[$code]=(int)$q->fetchColumn();}
$class=$model->classifySample(1,$ids);
verify($class['aashto']==='A-2-6'&&$class['uscs']===null&&abs($class['ip']-19.5)<.11,'clasificación y D10 no medido');
verify($class['fuentes']['S01']['resultado_id']===$g['id'],'referencia de versión');
try{$model->classifySample(999,$ids);throw new LogicException('Otra muestra aceptada');}catch(InvalidArgumentException){}
try{$model->classifySample(1,['S01'=>$ids['S03'],'S03'=>$ids['S03'],'S04'=>$ids['S04']]);throw new LogicException('Tipo incorrecto aceptado');}catch(InvalidArgumentException){}
require_once __DIR__.'/CompactacionTest.php';
$extreme=[];
foreach([[TechnicalForm::PN,'S09','dmcs',2000],[TechnicalForm::PM,'S10','dmcs',2000],[TechnicalForm::DMIN,'S11','dmin',1500],[TechnicalForm::DMAX,'S12','dmax',2000]] as $i=>[$def,$code,$key,$expected]){
    $saved=$model->save(1,'2026-12-02','10000000-0000-4000-8000-00000000000'.($i+6),1,$def,compInput($def));
    $q=$p->prepare('SELECT e.ensayo_codigo,r.datos FROM lab_resultados r JOIN lab_ejecuciones e ON e.id=r.ejecucion_id WHERE r.id=?');$q->execute([$saved['id']]);$row=$q->fetch();
    verify($row['ensayo_codigo']===$code,'código compactación');
    $data=json_decode($db->reportCrypto()->decryptBytes($saved['id'],$row['datos'],'lab_resultado'),true,512,JSON_THROW_ON_ERROR);
    verify(abs($data['resultados'][$key]-$expected)<.01,'densidad recuperada');
    $extreme[$code]=$saved['id'];
}
$relative=$model->relativeSample(1,$extreme,1800,'Medición ficticia');
verify(abs($relative['densidad_relativa_pct']-66.6666666667)<1e-6,'DR con referencias');
try{$model->relativeSample(999,$extreme,1800,'CI');throw new LogicException('Muestra ajena');}catch(InvalidArgumentException){}
require_once __DIR__.'/CBRTest.php';
$proctor=compInput(TechnicalForm::PM);$proctor['campos']['metodo']='B';$proctor['campos']['volumen_cm3']=2124;$proctor['campos']['golpes']=56;$proctor['campos']['masa_preparada_g']=30000;
foreach($proctor['tablas']['lecturas'] as &$r)$r['molde_humedo_g']=3000+($r['molde_humedo_g']-3000)*2124/944;unset($r);
$pr=$model->save(1,'2026-12-02','10000000-0000-4000-8000-000000000010',1,TechnicalForm::PM,$proctor);
$source=$model->cbrProctor(1,$pr['id']);verify($source['metodo']==='B','referencia B');
$input=cbrInput($pr['id']);$record=$model->save(1,'2026-12-02','10000000-0000-4000-8000-000000000011',1,TechnicalForm::CBR,$input);
$q=$p->prepare('SELECT e.ensayo_codigo,r.datos FROM lab_resultados r JOIN lab_ejecuciones e ON e.id=r.ejecucion_id WHERE r.id=?');$q->execute([$record['id']]);$row=$q->fetch();
$payload=json_decode($db->reportCrypto()->decryptBytes($record['id'],$row['datos'],'lab_resultado'),true,512,JSON_THROW_ON_ERROR);
verify($row['ensayo_codigo']==='S13'&&$payload['fuentes']['proctor']['resultado_id']===$pr['id']&&abs($payload['resultados']['cbr_objetivo']-39.8)<.11,'persistencia CBR con fuente');
try{$model->cbrProctor(999,$pr['id']);throw new LogicException('Proctor ajeno');}catch(InvalidArgumentException){}
$input['campos']['dmcs']=2001;try{$model->save(1,'2026-12-02','10000000-0000-4000-8000-000000000012',1,TechnicalForm::CBR,$input);throw new LogicException('Referencia manipulada');}catch(InvalidArgumentException){}
require_once __DIR__.'/TerrenoTest.php';
$p->exec(file_get_contents(__DIR__.'/../../database/crear_catalogo_materiales.sql'));
$p->exec("INSERT INTO lab_material_detalle(material_id,tipo_id,identificacion,procedencia,proveedor,creado_por) SELECT 1,id,'MAT-CI','Empréstito ficticio','Proveedor CI',1 FROM lab_tipos_material ORDER BY id LIMIT 1");
$p->exec("ALTER TABLE ot_ordenes ADD estado VARCHAR(20) NOT NULL DEFAULT 'pendiente'");
$p->exec("CREATE TABLE ot_obra_vinculos(ot_id BIGINT UNSIGNED PRIMARY KEY,obra_id BIGINT UNSIGNED NOT NULL) ENGINE=InnoDB");
$p->exec("INSERT INTO ot_ordenes(id) VALUES(1)");
$p->exec("INSERT INTO ot_obra_vinculos VALUES(1,1)");
[$common,$rows]=fieldInput();$common['referencia']='proctor';$common['proctor_id']=$extreme['S10'];
$batch=$model->fieldBatch('S14',$common,$rows,1,true);verify(count($batch['controles'])===14,'lote 14');
verify(abs($batch['controles'][0]['resultados']['compactacion_pct']-90)<1e-8,'compactación con fuente');
$recovered=$model->fieldResults(1);verify(count($recovered)===14,'recarga lote cifrado');
verify($recovered[0]['contexto']['material']['procedencia']==='Empréstito ficticio','procedencia recuperada');
$again=$model->fieldBatch('S14',$common,$rows,1,true);verify($again['controles'][0]['repetido']===true&&(int)$p->query("SELECT COUNT(*) FROM lab_puntos_control")->fetchColumn()===14,'reintento lote');
verify((int)$p->query("SELECT COUNT(*) FROM lab_ejecuciones WHERE punto_id IS NOT NULL AND muestra_id IS NULL")->fetchColumn()===14,'sujeto punto no muestra');
[$cc,$rr]=fieldInput(2,'S15');$cc['referencia']='relativa';$cc['dmin_id']=$extreme['S11'];$cc['dmax_id']=$extreme['S12'];
$rr[0]['punto']['codigo']='CONO-1';$rr[0]['client_uuid']='30000000-0000-4000-8000-000000000001';$rr[1]['client_uuid']='30000000-0000-4000-8000-000000000002';
try{$model->fieldBatch('S15',$cc,$rr,1,true);throw new LogicException('Código existente aceptado');}catch(RuntimeException $e){verify($e->getCode()===409,'conflicto');}
verify((int)$p->query("SELECT COUNT(*) FROM lab_puntos_control")->fetchColumn()===14,'rollback atómico');
$rr[1]['punto']['codigo']='CONO-2';$cone=$model->fieldBatch('S15',$cc,$rr,1,true);
verify(abs($cone['controles'][0]['resultados']['densidad_relativa_pct']-66.6666666667)<1e-6,'DR de punto');
require_once __DIR__.'/ExploracionTest.php';
$p->exec(file_get_contents(__DIR__.'/../../database/crear_exploraciones.sql'));
$p->exec("INSERT INTO lab_materiales(id,obra_id,nombre,creado_por) VALUES(2,1,'Grava ficticia',1)");
$p->exec("INSERT INTO lab_muestras(id,material_id,codigo,fecha,creado_por) VALUES(2,2,'M-CI-2','2026-12-02',1)");
$ex=exInput();$uuid='40000000-0000-4000-8000-000000000001';
$exSaved=$model->saveExploration($ex,1,$uuid);$exAgain=$model->saveExploration($ex,1,$uuid);
verify($exAgain['repetido']&&$exAgain['id']===$exSaved['id'],'idempotencia calicata');
$rec=$model->explorationResults(1);
verify(count($rec)===1&&count($rec[0]['muestras_vinculadas'])===2&&$rec[0]['muestras_vinculadas'][1]['material_id']===2,'distintos materiales');
verify(str_starts_with($p->query("SELECT datos FROM lab_exploraciones")->fetchColumn(),'enc:v1:'),'cifrado calicata');
$bad=$ex;$bad['campos']['codigo']='CAL-02';$bad['tablas']['muestras'][0]['muestra_id']=999;
try{$model->saveExploration($bad,1,'40000000-0000-4000-8000-000000000002');throw new LogicException('Muestra inexistente');}catch(InvalidArgumentException){}
verify((int)$p->query("SELECT COUNT(*) FROM lab_exploraciones")->fetchColumn()===1,'rollback exploración');
require_once __DIR__.'/HidraulicaTest.php';
$p->exec(file_get_contents(__DIR__.'/../../database/agregar_absorcion_terreno.sql'));
foreach(['S17','S35'] as $i=>$code){
 $uuid='50000000-0000-4000-8000-00000000000'.($i+1);$input=hydroInput($code);
 $savedWater=$model->waterSave($code,$input,1,$uuid);$againWater=$model->waterSave($code,$input,1,$uuid);
 verify($againWater['controles'][0]['repetido']&&$savedWater['controles'][0]['id']===$againWater['controles'][0]['id'],'idempotencia hidráulica');
}
$waterRecovered=$model->waterResults(1);verify(count($waterRecovered)===2&&$waterRecovered[0]['contexto']['material']['procedencia']==='Empréstito ficticio','recarga hidráulica');
verify(count($model->fieldResults(1))===16,'no mezcla densidades');
require_once __DIR__.'/ComplementariosTest.php';
$p->exec(file_get_contents(__DIR__.'/../../database/agregar_controles_complementarios.sql'));
foreach(['S18','S36','S37','S38'] as $i=>$code){
 $uuid='60000000-0000-4000-8000-00000000000'.($i+1);$input=extraInput($code);
 $savedExtra=$model->waterSave($code,$input,1,$uuid);$againExtra=$model->waterSave($code,$input,1,$uuid);
 verify($againExtra['controles'][0]['repetido']&&$savedExtra['controles'][0]['id']===$againExtra['controles'][0]['id'],'idempotencia complementarios');
}
verify(count($model->waterResults(1))===6&&count($model->fieldResults(1))===16,'recuperación complementarios separada');
$p->exec(file_get_contents(__DIR__.'/../../database/crear_revision_tecnica_piloto.sql'));
$p->exec(file_get_contents(__DIR__.'/../../database/crear_referencias_externas_piloto.sql'));
$p->exec(file_get_contents(__DIR__.'/../../database/crear_revocaciones_referencia_piloto.sql'));
$p->exec("CREATE TABLE usuarios(id INT UNSIGNED PRIMARY KEY,activo TINYINT NOT NULL) ENGINE=InnoDB");
$p->exec(file_get_contents(__DIR__.'/../../database/crear_perfiles_usuarios.sql'));
$p->exec("INSERT INTO usuarios VALUES(1,1),(2,1),(3,1),(4,1)");
$p->exec("INSERT INTO usuario_perfiles(usuario_id,nombre,rol) VALUES(1,'CI admin','administrador'),(2,'CI lab','laboratorista'),(3,'CI digit','digitador'),(4,'CI admin2','administrador')");
$p->exec(file_get_contents(__DIR__.'/../../database/crear_competencias_tecnicas_piloto.sql'));
$expiry=gmdate('Y-m-d',strtotime('+30 days'));
try{$model->requireCompetence(2,'S02');throw new LogicException('Competencia inexistente');}catch(RuntimeException $e){verify($e->getCode()===403,'denegación sin autorización');}
try{$model->changeCompetence(1,1,'S02','otorgada',$expiry,'CI');throw new LogicException('Autoasignación');}catch(InvalidArgumentException){}
try{$model->changeCompetence(1,3,'S02','otorgada',$expiry,'CI');throw new LogicException('Digitador autorizado a revisar');}catch(InvalidArgumentException){}
foreach(['S02','S10','S11','S12','S14','S16','REF_PROCTOR','REF_RELATIVA','EXT_PROCTOR'] as $scope)$model->changeCompetence(1,2,$scope,'otorgada',$expiry,'Evidencia ficticia CI');
verify($model->requireCompetence(2,'S02')['codigo']==='S02','permiso específico');
try{$model->requireCompetence(2,'S01');throw new LogicException('Competencia de otro ensayo');}catch(RuntimeException $e){verify($e->getCode()===403,'aislamiento por código');}

$rv=$model->reviewDetail('resultado',$first['id']);
$model->reviewAction('resultado',$first['id'],1,'solicitado',$rv['hash'],'Solicitud ficticia');
try{$model->reviewAction('resultado',$first['id'],1,'aprobado_piloto',$rv['hash'],'Autoaprobación',true);throw new LogicException('Autoaprobación');}catch(RuntimeException $e){verify($e->getCode()===409,'segundo usuario');}
$model->reviewAction('resultado',$first['id'],2,'devuelto',$rv['hash'],'Revisar masa');
$changed=['campos'=>['observaciones'=>'Corrección ficticia'],'tablas'=>['lecturas'=>[['masa_humeda'=>121,'masa_seca'=>110,'tara'=>10]]]];
$cor=$model->correctSample($first['id'],1,$rv['hash'],'Corrige transcripción',$changed);
$old=$model->reviewDetail('resultado',$first['id']);$new=$model->reviewDetail('resultado',$cor['id']);
verify($old['registro']['estado']==='reemplazado'&&$old['contenido']['resultados']['humedad_1']==10&&$new['registro']['version']==2&&$new['contenido']['resultados']['humedad_1']==11,'versión y original conservado');
$model->reviewAction('resultado',$cor['id'],1,'solicitado',$new['hash'],'Nueva versión');
$model->reviewAction('resultado',$cor['id'],2,'aprobado_piloto',$new['hash'],'Revisión ficticia',true);
verify($model->reviewDetail('resultado',$cor['id'])['registro']['estado']==='borrador','no aprobar oficialmente');
foreach(['S10','S11','S12'] as $code){
 $id=$extreme[$code];$rv=$model->reviewDetail('resultado',$id);$model->reviewAction('resultado',$id,1,'solicitado',$rv['hash'],'CI');$model->reviewAction('resultado',$id,2,'aprobado_piloto',$rv['hash'],'CI',true);
}
$ref=$model->createPilotReference(2,'proctor',$extreme['S10'],null,'CI');verify($model->pilotReference($ref['id'])['valores']['dmcs_kg_m3']==2000,'referencia Proctor revisada');
$ref=$model->createPilotReference(2,'relativa',$extreme['S11'],$extreme['S12'],'CI');verify($model->pilotReference($ref['id'])['valores']['dmin_kg_m3']==1500,'referencia DR revisada');
$rv=$model->reviewDetail('exploracion',$exSaved['id']);$model->reviewAction('exploracion',$exSaved['id'],1,'solicitado',$rv['hash'],'CI');$model->reviewAction('exploracion',$exSaved['id'],2,'aprobado_piloto',$rv['hash'],'CI',true);
verify($model->reviewDetail('exploracion',$exSaved['id'])['revision']==='aprobado_piloto','revisión calicata');
$pr=$model->createPilotReference(2,'proctor',$extreme['S10'],null,'CI');$drref=$model->createPilotReference(2,'relativa',$extreme['S11'],$extreme['S12'],'CI');
verify(count($model->fieldReferenceCandidates(1,1,'proctor')['referencias'])===1,'candidatos por material');
verify(count($model->fieldReferenceCandidates(1,2,'proctor')['referencias'])===0,'sin candidatos de otro material');
[$c,$rr]=fieldInput(2);$c['referencia']='proctor_revisado';$c['referencia_revisada_id']=$pr['id'];$c['aplicabilidad']='Mismo material ficticio';
foreach($rr as $i=>&$row){$row['punto']['codigo']='REVISADO-'.($i+1);$row['client_uuid']='70000000-0000-4000-8000-00000000000'.($i+1);}unset($row);
$preview=$model->fieldBatch('S14',$c,$rr,1,false);
verify(abs($preview['controles'][0]['resultados']['compactacion_pct']-90)<1e-8,'compactación revisada');
$saveRef=$model->fieldBatch('S14',$c,$rr,1,true);
$retry=$model->fieldBatch('S14',$c,$rr,1,true);verify($retry['controles'][0]['repetido']===true,'reintento revisado');
$refControl=$saveRef['controles'][0]['id'];$rv=$model->reviewDetail('resultado',$refControl);
verify($rv['contenido']['referencia_revisada']['id']===$pr['id']&&$rv['contenido']['referencia_revisada']['fuentes'][0]['resultado_id']===$extreme['S10'],'instantánea cifrada');
$model->reviewAction('resultado',$refControl,1,'solicitado',$rv['hash'],'CI');$model->reviewAction('resultado',$refControl,2,'aprobado_piloto',$rv['hash'],'CI',true);
$bad=$c;$bad['material_id']=2;try{$model->fieldBatch('S14',$bad,$rr,1,false);throw new LogicException('Referencia ajena');}catch(InvalidArgumentException){}
$bad=$c;$bad['referencia_revisada_id']=$drref['id'];try{$model->fieldBatch('S14',$bad,$rr,1,false);throw new LogicException('Método incompatible');}catch(InvalidArgumentException){}
[$c2,$rr2]=fieldInput(1,'S15');$c2['referencia']='relativa_revisada';$c2['referencia_revisada_id']=$drref['id'];$c2['aplicabilidad']='CI';$rr2[0]['punto']['codigo']='DR-REV';$rr2[0]['client_uuid']='70000000-0000-4000-8000-000000000003';
$v=$model->fieldBatch('S15',$c2,$rr2,1,true);verify(abs($v['controles'][0]['resultados']['densidad_relativa_pct']-66.6666666667)<1e-6,'DR revisada');
$p->prepare("UPDATE lab_resultados SET estado='anulado' WHERE id=?")->execute([$extreme['S10']]);
verify(count($model->fieldReferenceCandidates(1,1,'proctor')['referencias'])===0,'fuente invalidada excluida');
try{$model->fieldBatch('S14',$c,$rr,1,false);throw new LogicException('Fuente invalidada');}catch(InvalidArgumentException){}
verify($model->reviewDetail('resultado',$refControl)['contenido']['referencia_revisada']['id']===$pr['id'],'histórico intacto');
require_once __DIR__.'/ReferenciasExternasTest.php';
$p->exec(file_get_contents(__DIR__.'/../../database/crear_referencias_externas_piloto.sql'));
$ext=externalInput();$external=$model->createExternalReference(1,$ext);$eid=$external['id'];
verify($model->createExternalReference(1,$ext)['repetido']===true,'idempotencia externa');
$extBad=$ext;$extBad['dmcs']=2.2;try{$model->createExternalReference(1,$extBad);throw new LogicException('Documento sobrescrito');}catch(RuntimeException $e){verify($e->getCode()===409,'no sobrescritura');}
$detail=$model->externalReferenceDetail($eid);verify($detail['estado']==='pendiente','estado inicial externo');
verify(count($model->fieldReferenceCandidates(1,1,'proctor','externo')['referencias'])===0,'pendiente excluida');
try{$model->reviewExternalReference($eid,1,$detail['hash'],'revisada','CI',true);throw new LogicException('Autoaprobación externa');}catch(RuntimeException $e){verify($e->getCode()===409,'segundo usuario externo');}
$model->reviewExternalReference($eid,2,$detail['hash'],'revisada','Cotejo ficticio',true);
verify(count($model->fieldReferenceCandidates(1,1,'proctor','externo')['referencias'])===1,'externa revisada elegible');
verify(count($model->fieldReferenceCandidates(1,2,'proctor','externo')['referencias'])===0,'externa otro material');
[$cx,$rx]=fieldInput(1);$cx['referencia']='proctor_externo';$cx['referencia_revisada_id']=$eid;$cx['aplicabilidad']='CI';$rx[0]['punto']['codigo']='EXT-P';$rx[0]['client_uuid']='80000000-0000-4000-8000-000000000001';
$x=$model->fieldBatch('S14',$cx,$rx,1,true);verify(abs($x['controles'][0]['resultados']['compactacion_pct']-100*1800/2100)<1e-8,'compactación externa');
$rid=$x['controles'][0]['id'];$rv=$model->reviewDetail('resultado',$rid);verify($rv['contenido']['referencia_revisada']['origen']==='externo'&&$rv['contenido']['referencia_revisada']['documento_original']['informe']==='CI-EXT','instantánea externa');
$model->reviewAction('resultado',$rid,1,'solicitado',$rv['hash'],'CI');$model->reviewAction('resultado',$rid,2,'aprobado_piloto',$rv['hash'],'CI',true);
$ext['informe']='CI-EXT-RECH';$reject=$model->createExternalReference(1,$ext);$rd=$model->externalReferenceDetail($reject['id']);$model->reviewExternalReference($reject['id'],2,$rd['hash'],'rechazada','No corresponde',false);
$cx['referencia_revisada_id']=$reject['id'];try{$model->fieldBatch('S14',$cx,$rx,1,false);throw new LogicException('Referencia rechazada');}catch(InvalidArgumentException){}
$affected=$model->affectedResults('resultado',$extreme['S10']);
verify(count($affected['resultados'])>=2,'dependencias Proctor histórico detectadas');
$model->revokePilotReference('externo',$eid,2,'CI referencia incorrecta');
verify(count($model->fieldReferenceCandidates(1,1,'proctor','externo')['referencias'])===0,'externa revocada excluida');
$rv=$model->reviewDetail('resultado',$rid);verify($rv['dependencias']['estado']==='afectado','control aprobado afectado');
verify(count($model->affectedResults('externo',$eid)['resultados'])===1,'dependiente externo localizado');
$model->reviewAction('resultado',$rid,2,'reabrir',$rv['hash'],'CI revisión de antecedente');
$extNew=externalInput();$extNew['version_documento']='2';$extNew['dmcs']='2,0';$nr=$model->createExternalReference(1,$extNew);$d=$model->externalReferenceDetail($nr['id']);$model->reviewExternalReference($nr['id'],2,$d['hash'],'revisada','CI',true);
$fixed=$model->correctFieldReference($rid,1,$rv['hash'],'CI corrige referencia','proctor_externo',$nr['id'],'CI mismo material');
$fixedDetail=$model->reviewDetail('resultado',$fixed['id']);$prev=$model->reviewDetail('resultado',$rid);
verify($fixedDetail['registro']['version']==2&&$prev['registro']['estado']==='reemplazado'&&abs($fixedDetail['contenido']['resultados']['compactacion_pct']-90)<1e-8,'recalcular nueva versión');
verify(abs($prev['contenido']['resultados']['compactacion_pct']-100*1800/2100)<1e-8,'valor histórico intacto');
$model->reviewAction('resultado',$fixed['id'],1,'solicitado',$fixedDetail['hash'],'CI');$model->reviewAction('resultado',$fixed['id'],2,'aprobado_piloto',$fixedDetail['hash'],'CI',true);
// Minimal report administrative fixture: mirror actual queried columns in isolated database.
$p->exec("CREATE TABLE empresas(id BIGINT UNSIGNED PRIMARY KEY,razon_social VARCHAR(180) NOT NULL) ENGINE=InnoDB");
$p->exec("INSERT INTO empresas VALUES(1,'Empresa ficticia CI')");
$p->exec("ALTER TABLE obras ADD empresa_id BIGINT UNSIGNED NOT NULL DEFAULT 1");
$p->exec("ALTER TABLE ot_ordenes ADD numero_ot VARCHAR(40), ADD cliente VARCHAR(180), ADD obra VARCHAR(180), ADD destino VARCHAR(240), ADD comuna VARCHAR(120)");
$p->exec("UPDATE ot_ordenes SET numero_ot='OT-CI',cliente='Cliente ficticio',obra='Obra ficticia',destino='Dirección ficticia',comuna='Comuna ficticia' WHERE id=1");
$ids=[$fixed['id']];
[$reportCommon,$reportRows]=fieldInput(13);$reportCommon['referencia']='proctor_externo';$reportCommon['referencia_revisada_id']=$nr['id'];$reportCommon['aplicabilidad']='CI';
foreach($reportRows as $i=>&$row){$row['punto']['codigo']='INF-CI-'.($i+1);$row['client_uuid']=sprintf('90000000-0000-4000-8000-%012d',$i+1);}unset($row);
$batch=$model->fieldBatch('S14',$reportCommon,$reportRows,1,true);
foreach($batch['controles'] as $r){$detail=$model->reviewDetail('resultado',$r['id']);$model->reviewAction('resultado',$r['id'],1,'solicitado',$detail['hash'],'CI');$model->reviewAction('resultado',$r['id'],2,'aprobado_piloto',$detail['hash'],'CI',true);$ids[]=$r['id'];}
$report=$model->densityReport(1,$ids);
verify($report['cantidad']===14&&array_map(fn($p)=>count($p['controles']),$report['paginas'])===[6,6,2],'paginación 14 controles');
verify($report['paginas'][0]['fin_informe']===false&&$report['paginas'][1]['fin_informe']===false&&$report['paginas'][2]['fin_informe']===true,'fin solo última');
verify($report['paginas'][0]['encabezado']===$report['paginas'][2]['encabezado']&&$report['emision_oficial']===false,'encabezado repetido y bloqueo oficial');
verify(count(array_filter($model->densityReportCandidates(1)['controles'],fn($v)=>$v['elegible']))>=14,'candidatos revisados');
try{$model->densityReport(1,[$rid]);throw new LogicException('Histórico elegible');}catch(RuntimeException $e){verify($e->getCode()===409,'histórico bloqueado');}
try{$model->densityReport(1,[$ids[0],$ids[0]]);throw new LogicException('Duplicado elegible');}catch(InvalidArgumentException){}
$p->exec(file_get_contents(__DIR__.'/../../database/crear_vinculo_ensayos_ot.sql'));
foreach(['S01','S13'] as $code)$model->changeCompetence(1,2,$code,'otorgada',$expiry,'CI');
$cbrId=$record['id'];$cbrDetail=$model->reviewDetail('resultado',$cbrId);$cbrSource=$cbrDetail['contenido']['fuentes']['proctor']['resultado_id'];
foreach([$g['id'],$cbrSource,$cbrId] as $rId){$rv=$model->reviewDetail('resultado',$rId);$model->reviewAction('resultado',$rId,1,'solicitado',$rv['hash'],'CI');$model->reviewAction('resultado',$rId,2,'aprobado_piloto',$rv['hash'],'CI',true);}
$labIds=[$g['id'],$cbrId,$extreme['S11'],$extreme['S12']];
try{$model->composedReport(1,$labIds,$ids);throw new LogicException('Antecedente sin justificación');}catch(InvalidArgumentException){}
$combined=$model->composedReport(1,$labIds,$ids,'Antecedentes de misma obra ficticia, selección explícita');
verify($combined['cantidad']===18&&count($combined['paginas'])===10,'composición 4 ensayos + 14 controles + 3 gráficos');
verify($combined['paginas'][0]['seccion']==='laboratorio'&&$combined['paginas'][2]['metodo']==='S13'&&count($combined['paginas'][7]['controles'])===6&&$combined['paginas'][9]['fin_informe']===true,'secciones y numeración global');
verify($combined['paginas'][0]['ensayo']['es_antecedente']===true&&$combined['paginas'][0]['ensayo']['ot_origen']===null,'sin atribución falsa a OT');
verify(count(array_filter($model->labReportCandidates(1)['ensayos'],fn($x)=>$x['elegible']))>=4,'candidatos laboratorio');
verify(count($model::reportCatalog())===19,'catálogo de 19 tipos');
$typed=$model->composedReport(1,[$g['id'],$cbrId],$ids,'CI',[],[$exSaved['id']],'I09');
verify($typed['tipo_informe']['id']==='I09'&&$typed['paginas'][count($typed['paginas'])-1]['fin_informe']===true,'combinación estratigrafía');
$graphs=array_values(array_filter($combined['paginas'],fn($p)=>$p['seccion']==='grafico'));
verify(count($graphs)===3&&$graphs[0]['grafico']['log_x']===true&&$graphs[0]['grafico']['limites_y']===[0,100],'granulometría logarítmica');
$granGraph=$graphs[0]['grafico']['series'][0]['puntos'];verify($granGraph[0]['x']==.08&&abs($granGraph[0]['y']-12)<1e-9,'valores granulométricos exactos');
verify($graphs[2]['grafico']['marcadores'][0]['y']===$combined['paginas'][2]['ensayo']['resultados']['cbr_objetivo'],'CBR objetivo conservado');
verify($graphs[0]['origen_grafico']['hash']===$combined['paginas'][0]['ensayo']['hash'],'trazabilidad gráfico');
$proctorReport=$model->composedReport(1,[$cbrSource],[],'CI');
verify(count($proctorReport['paginas'])===2&&$proctorReport['paginas'][1]['grafico']['marcadores'][0]['y']===$proctorReport['paginas'][0]['ensayo']['pico_estimado']['densidad_seca_kg_m3'],'máximo Proctor conservado');
$profile=array_values(array_filter($typed['paginas'],fn($p)=>$p['seccion']==='perfil'));
verify(count($profile)===1&&$profile[0]['perfil']['desde_m']==0&&$profile[0]['perfil']['hasta_m']==$profile[0]['perfil']['profundidad_total_m'],'perfil proporcional');
verify(count(array_filter($typed['paginas'],fn($p)=>$p['fin_informe']))===1,'fin global único');
try{$model->composedReport(1,[$g['id']],[],'CI',[],[],'I02');throw new LogicException('Tipo incompleto');}catch(InvalidArgumentException){}
try{$model->composedReport(1,[$extreme['S11']],[],'CI',[],[],'I01');throw new LogicException('Extremos incompletos');}catch(InvalidArgumentException){}
verify($model->composedReport(1,[$extreme['S11'],$extreme['S12']],[],'CI',[],[],'I01')['cantidad']===2,'par extremos');
$napaReport=$model->composedReport(1,[],[],'',[],[$exSaved['id']],'I17');
foreach($napaReport['paginas'] as $page)verify($page['tabla']['nombre']==='Observaciones de napa freática','solo tabla napa');
$extraMap=['S35'=>'I13','S17'=>'I14','S36'=>'I15','S37'=>'I16','S38'=>'I18','S18'=>'I19'];
foreach($extraMap as $scope=>$type){
 $model->changeCompetence(1,2,$scope,'otorgada',$expiry,'CI');
 $q=$p->prepare('SELECT r.id FROM lab_resultados r JOIN lab_ejecuciones e ON e.id=r.ejecucion_id WHERE e.ensayo_codigo=?');$q->execute([$scope]);$extraId=(int)$q->fetchColumn();$rv=$model->reviewDetail('resultado',$extraId);
 $model->reviewAction('resultado',$extraId,1,'solicitado',$rv['hash'],'CI');$model->reviewAction('resultado',$extraId,2,'aprobado_piloto',$rv['hash'],'CI',true);
 $doc=$model->composedReport(1,[],[],'',[$extraId],[],$type);verify($doc['cantidad']===1&&$doc['paginas'][0]['metodo']===$scope,'formato complementario '.$type);
}
verify(count(array_filter($model->extraReportCandidates(1,'resultado')['registros'],fn($v)=>$v['elegible']))===6,'candidatos extra');
verify(count(array_filter($model->extraReportCandidates(1,'exploracion')['registros'],fn($v)=>$v['elegible']))===1,'candidato exploración');
require_once __DIR__.'/../src/Core/PilotReportPdf.php';
$pdf=\Demo\Core\PilotReportPdf::render($typed);
verify(str_starts_with($pdf,'%PDF-1.4')&&str_ends_with($pdf,"%%EOF\n"),'PDF servidor combinado');
verify(strlen($pdf)>5000,'PDF no vacío');
$p->exec(file_get_contents(__DIR__.'/../../database/crear_informes_archivados_piloto.sql'));
$uuid='a0000000-0000-4000-8000-000000000001';
$arch=$model->archiveCreate(1,1,[],$ids,'',[],[],'I11',$uuid);
verify($arch['numero']==='PIL-OB1-000001'&&$arch['version']===1,'correlativo piloto separado');
$again=$model->archiveCreate(1,1,[],$ids,'',[],[],'I11',$uuid);
verify($again['repetido']&&$again['version_id']===$arch['version_id'],'reintento idempotente');
try{$model->archiveCreate(1,1,[],[$ids[0]],'',[],[],'I11',$uuid);throw new LogicException('UUID reutilizado');}catch(RuntimeException $e){verify($e->getCode()===409,'UUID distinto contenido bloqueado');}
$aid=$arch['version_id'];$savedPdf=$model->archivePdf($aid)['pdf'];verify(hash('sha256',$savedPdf)===$arch['pdf_hash'],'bytes exactos');
$q=$p->prepare('SELECT datos,pdf FROM lab_informes_versiones_piloto WHERE id=?');$q->execute([$aid]);$enc=$q->fetch();verify(str_starts_with($enc['datos'],'enc:v1:')&&str_starts_with($enc['pdf'],'enc:v1:'),'archivo cifrado');
try{$model->archiveReview($aid,1,$arch['pdf_hash'],'Cotejo ficticio',true);throw new LogicException('Auto revisión');}catch(RuntimeException $e){verify($e->getCode()===409,'autor no revisa informe');}
$model->archiveReview($aid,2,$arch['pdf_hash'],'Cotejo ficticio CI',true);
verify($model->archiveDetail($aid)['revision']['pdf_hash']===$arch['pdf_hash'],'constancia ligada a PDF');
$v2=$model->archiveCreate(1,1,[],[$ids[0]],'',[],[],'I11','a0000000-0000-4000-8000-000000000002',$aid,'Corrección ficticia CI');
verify($v2['numero']===$arch['numero']&&$v2['version']===2,'misma numeración nueva versión');
try{$model->archivePdf($aid);throw new LogicException('Histórico vigente');}catch(RuntimeException $e){verify($e->getCode()===409,'histórico bloqueado normalmente');}
verify($model->archivePdf($aid,true)['pdf']===$savedPdf,'histórico exacto');
$newReport=$model->archiveCreate(1,1,[],[$ids[1]],'',[],[],'I11','a0000000-0000-4000-8000-000000000003');
verify($newReport['numero']==='PIL-OB1-000002'&&count($model->archiveList(1)['versiones'])===3,'correlativo por obra e historial');
$model->revokePilotReference('externo',$nr['id'],2,'CI revoca informe');
verify($model->archiveDetail($v2['version_id'])['vigencia']['estado']==='afectado','archivo afectado por revocación');
try{$model->archivePdf($v2['version_id']);throw new LogicException('PDF afectado disponible normalmente');}catch(RuntimeException $e){verify($e->getCode()===409,'archivo afectado bloqueado');}
verify(hash('sha256',$model->archivePdf($v2['version_id'],true)['pdf'])===$v2['pdf_hash'],'copia histórica conserva bytes');
try{$model->composedReport(1,$labIds,$ids,'CI');throw new LogicException('Combinado inválido');}catch(RuntimeException $e){verify($e->getCode()===409,'bloqueo combinado');}
try{$model->densityReport(1,$ids);throw new LogicException('Informe con fuente revocada');}catch(RuntimeException $e){verify($e->getCode()===409,'referencia revocada bloquea regeneración');}

require_once __DIR__.'/../src/Models/Laboratorio.php';
$p->exec("ALTER TABLE catalogo_servicios ADD nombre VARCHAR(180) NOT NULL DEFAULT 'CI'");
$p->exec("INSERT INTO catalogo_servicios(id,nombre) VALUES(101,'Granulometría CI'),(102,'Densidades CI')");
$p->exec("CREATE TABLE ot_servicios(ot_id BIGINT UNSIGNED NOT NULL,servicio_id BIGINT UNSIGNED NOT NULL,cantidad INT UNSIGNED NOT NULL,servicio_nombre VARCHAR(180),unidad VARCHAR(60),PRIMARY KEY(ot_id,servicio_id)) ENGINE=InnoDB");
$p->exec("INSERT INTO ot_servicios VALUES(1,101,1,'Granulometría CI','ensayo'),(1,102,2,'Densidades CI','control')");
$p->exec("INSERT INTO servicio_ensayos VALUES(101,'gran'),(102,'dens')");
$p->exec(file_get_contents(__DIR__.'/../../database/crear_tareas_laboratorio.sql'));
$legacyModel=new \Demo\Models\Laboratorio($db);$plan=$legacyModel->prepararTareas(1,1);
verify(count($plan['tareas'])===3,'preparar tareas contratadas');
$gt=(int)$plan['tareas'][0]['id'];$dt=(int)$plan['tareas'][1]['id'];$dt2=(int)$plan['tareas'][2]['id'];
$detail=$model->reviewDetail('resultado',$g['id']);
try{$model->operationalLink(1,$dt,$g['id'],1,$detail['hash']);throw new LogicException('Método incompatible vinculado');}catch(InvalidArgumentException){}
$before=(int)$p->query('SELECT COUNT(*) FROM lab_ejecuciones')->fetchColumn();
$link=$model->operationalLink(1,$gt,$g['id'],1,$detail['hash']);
verify($model->operationalLink(1,$gt,$g['id'],1,$detail['hash'])['repetido'],'vínculo idempotente');
$fd=$model->reviewDetail('resultado',$ids[0]);
$model->operationalLink(1,$dt,$ids[0],1,$fd['hash']);
try{$model->operationalLink(1,$dt2,$ids[0],1,$fd['hash']);throw new LogicException('Ejecución duplicada');}catch(RuntimeException $e){verify($e->getCode()===409,'ejecución única');}
verify((int)$p->query('SELECT COUNT(*) FROM lab_ejecuciones')->fetchColumn()===$before,'no duplicar ensayos');
$op=$model->operationalSummary(1);
verify($op['conteos']['revisado_piloto']===1&&$op['conteos']['afectado']===1&&$op['conteos']['pendiente']===1&&$op['entrega_cliente']===false,'seguimiento OT por revisión y dependencia');
verify($op['informes_archivados']===2,'familias de informes no equivalen a entrega');
$p->exec("UPDATE ot_servicios SET cantidad=3 WHERE servicio_id=102 AND ot_id=1");
$fd2=$model->reviewDetail('resultado',$ids[1]);
try{$model->operationalLink(1,$dt2,$ids[1],1,$fd2['hash']);throw new LogicException('Cambios no conciliados');}catch(RuntimeException $e){verify($e->getCode()===409,'bloqueo cambio servicios');}

$model->changeCompetence(1,2,'S02','revocada',null,'CI revoca');
try{$model->requireCompetence(2,'S02');throw new LogicException('Revocación ignorada');}catch(RuntimeException $e){verify($e->getCode()===403,'revocación inmediata');}
verify(count($model->competenceHistory(2,'S02')['historial'])===2,'historial competencia');
verify($model->reviewDetail('resultado',$cor['id'])['historial'][0]['detalle']['competencia']['codigo']==='S02','evidencia histórica autorización');
$p->exec("UPDATE usuario_perfiles SET version_credenciales=2 WHERE usuario_id=2");
try{$model->requireCompetence(2,'S14');throw new LogicException('Credenciales cambiadas');}catch(RuntimeException $e){verify($e->getCode()===403,'cambio de credenciales invalida permiso');}
echo "OK MariaDB: persistencia cifrada, recarga, idempotencia, conflicto y rollback\n";
