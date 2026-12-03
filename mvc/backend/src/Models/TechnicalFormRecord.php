<?php
declare(strict_types=1);
namespace Demo\Models;

use Demo\Core\Database;
use Demo\Core\TechnicalForm;
use InvalidArgumentException;
use RuntimeException;

/** Persistencia de borradores piloto. El controlador valida sesión y configuración. */
final class TechnicalFormRecord {
    public function __construct(private Database $db) {}
    /** Selección explícita de versiones, no escoger automáticamente el último ensayo. */
    public function classificationCandidates(int $sample): array {
        $q=$this->db->connection()->prepare("SELECT r.id,r.version,e.ensayo_codigo,e.fecha FROM lab_resultados r JOIN lab_ejecuciones e ON e.id=r.ejecucion_id WHERE e.muestra_id=? AND r.estado='borrador' AND e.ensayo_codigo IN ('S01','S03','S04') ORDER BY r.id DESC LIMIT 200");
        $q->execute([$sample]);return $q->fetchAll();
    }
    public function classifySample(int $sample,array $ids): array {
        $q=$this->db->connection()->prepare("SELECT r.id,r.version,r.datos,e.ensayo_codigo,e.muestra_id FROM lab_resultados r JOIN lab_ejecuciones e ON e.id=r.ejecucion_id WHERE r.id=? AND e.muestra_id=? AND e.ensayo_codigo=? AND r.estado='borrador'");
        $data=[];$sources=[];
        foreach(['S01'=>TechnicalForm::GRAN,'S03'=>TechnicalForm::LL,'S04'=>TechnicalForm::LP] as $code=>$def){
            $id=filter_var($ids[$code]??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            if($id===false)throw new InvalidArgumentException('Selecciona resultado '.$code);
            $q->execute([$id,$sample,$code]);$r=$q->fetch();
            if(!$r)throw new InvalidArgumentException('Resultado inexistente o de otra muestra: '.$code);
            $v=json_decode($this->db->reportCrypto()->decryptBytes($id,$r['datos'],'lab_resultado'),true,512,JSON_THROW_ON_ERROR);
            if(($v['definicion_id']??null)!==$def||($v['requiere_repeticion']??true)!==false)throw new InvalidArgumentException('Resultado incompatible o requiere repetición: '.$code);
            $data[$code]=$v;$sources[$code]=['resultado_id'=>$id,'version'=>(int)$r['version'],'definicion_id'=>$def];
        }
        $g=$data['S01'];$m=$g['mediciones']['campos'];
        if($m['b']>0&&(float)$m['corte_mm']!==80.0)throw new InvalidArgumentException('Sobretamaño excluido bajo 80 mm: clasificación pendiente');
        $ll=$data['S03']['resultados']['ll'];$lp=$data['S04']['resultados']['lp'];
        if(!is_numeric($ll)||!is_numeric($lp))throw new InvalidArgumentException('Piloto requiere LL y LP numéricos; NP pendiente de validación');
        return TechnicalForm::classify($g['curva'],(float)$ll,(float)$lp)+['muestra_id'=>$sample,'fuentes'=>$sources];
    }

    public function densityCandidates(int $sample): array {
        $q=$this->db->connection()->prepare("SELECT r.id,r.version,e.ensayo_codigo,e.fecha FROM lab_resultados r JOIN lab_ejecuciones e ON e.id=r.ejecucion_id WHERE e.muestra_id=? AND r.estado='borrador' AND e.ensayo_codigo IN ('S11','S12') ORDER BY r.id DESC LIMIT 200");
        $q->execute([$sample]);return $q->fetchAll();
    }
    public function relativeSample(int $sample,array $ids,float $field,string $origin): array {
        if(trim($origin)===''||mb_strlen($origin)>500)throw new InvalidArgumentException('Identifica la procedencia de la densidad de terreno declarada');
        $q=$this->db->connection()->prepare("SELECT r.id,r.version,r.datos FROM lab_resultados r JOIN lab_ejecuciones e ON e.id=r.ejecucion_id WHERE r.id=? AND e.muestra_id=? AND e.ensayo_codigo=? AND r.estado='borrador'");
        $values=[];$sources=[];
        foreach(['S11'=>[TechnicalForm::DMIN,'dmin'],'S12'=>[TechnicalForm::DMAX,'dmax']] as $code=>[$def,$key]){
            $id=filter_var($ids[$code]??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            if($id===false)throw new InvalidArgumentException('Selecciona resultado '.$code);
            $q->execute([$id,$sample,$code]);$r=$q->fetch();if(!$r)throw new InvalidArgumentException('Resultado ajeno o inexistente');
            $v=json_decode($this->db->reportCrypto()->decryptBytes($id,$r['datos'],'lab_resultado'),true,512,JSON_THROW_ON_ERROR);
            if(($v['definicion_id']??null)!==$def||($v['requiere_repeticion']??true)!==false||!is_numeric($v['resultados'][$key]??null))throw new InvalidArgumentException('Referencia incompatible o requiere repetir');
            $values[$code]=(float)$v['resultados'][$key];$sources[$code]=['resultado_id'=>$id,'version'=>(int)$r['version'],'definicion_id'=>$def];
        }
        $result=TechnicalForm::relativeDensity($values['S11'],$values['S12'],$field);
        $result['avisos'][]='Densidad de terreno declarada y referencias piloto no aprobadas. Vínculo a ensayo de campo y revisión pendientes.';
        return $result+['muestra_id'=>$sample,'fuentes'=>$sources,'origen_densidad_terreno'=>$origin];
    }

    public function cbrProctor(int $sample,int $id):array{
        $q=$this->db->connection()->prepare("SELECT r.id,r.version,r.datos,e.ensayo_codigo FROM lab_resultados r JOIN lab_ejecuciones e ON e.id=r.ejecucion_id WHERE r.id=? AND e.muestra_id=? AND r.estado='borrador' AND e.ensayo_codigo IN ('S09','S10')");
        $q->execute([$id,$sample]);$r=$q->fetch();if(!$r)throw new InvalidArgumentException('Proctor no encontrado para esta muestra');
        $v=json_decode($this->db->reportCrypto()->decryptBytes($id,$r['datos'],'lab_resultado'),true,512,JSON_THROW_ON_ERROR);
        $def=$r['ensayo_codigo']==='S09'?TechnicalForm::PN:TechnicalForm::PM;
        $method=$v['mediciones']['campos']['metodo']??null;
        if(($v['definicion_id']??null)!==$def||($v['requiere_repeticion']??true)!==false||!in_array($method,['B','D'],true)||!is_numeric($v['resultados']['dmcs']??null)||!is_numeric($v['resultados']['ho']??null))throw new InvalidArgumentException('Proctor incompatible: requiere B/D, DMCS y HO calculadas y sin repetición');
        return ['resultado_id'=>$id,'version'=>(int)$r['version'],'definicion_id'=>$def,'energia'=>$r['ensayo_codigo']==='S09'?'normal':'modificado','metodo'=>$method,'dmcs'=>$v['resultados']['dmcs'],'ho'=>$v['resultados']['ho']];
    }

    private function fieldSource(int $material,int $id,array $allowed):array{
        $q=$this->db->connection()->prepare("SELECT r.id,r.version,r.datos,e.ensayo_codigo,m.id AS muestra_id FROM lab_resultados r JOIN lab_ejecuciones e ON e.id=r.ejecucion_id JOIN lab_muestras m ON m.id=e.muestra_id WHERE r.id=? AND m.material_id=? AND r.estado='borrador'");
        $q->execute([$id,$material]);$r=$q->fetch();
        if(!$r||!isset($allowed[$r['ensayo_codigo']]))throw new InvalidArgumentException('Referencia incompatible o de otro material');
        [$def,$key]=$allowed[$r['ensayo_codigo']];
        $v=json_decode($this->db->reportCrypto()->decryptBytes($id,$r['datos'],'lab_resultado'),true,512,JSON_THROW_ON_ERROR);
        if(($v['definicion_id']??null)!==$def||($v['requiere_repeticion']??true)!==false||!is_numeric($v['resultados'][$key]??null))throw new InvalidArgumentException('Referencia no calculada o requiere repetición');
        return ['resultado_id'=>$id,'version'=>(int)$r['version'],'muestra_id'=>(int)$r['muestra_id'],'definicion_id'=>$def,'valor'=>(float)$v['resultados'][$key]];
    }
    public function fieldBatch(string $method,array $common,array $rows,int $actor,bool $write):array{
        $records=TechnicalForm::fieldBatch($method,$common,$rows);
        if(in_array($records[0]['contexto']['comunes']['referencia'],['proctor_revisado','relativa_revisada','proctor_externo','relativa_externa'],true))$this->reviewReady();
        return $this->persistFieldRecords($method,$records,$rows,$actor,$write);
    }
    public function waterSave(string $method,array $input,int $actor,string $uuid):array{
        return $this->persistFieldRecords($method,[TechnicalForm::waterResult($method,$input)],[['client_uuid'=>$uuid]],$actor,true);
    }
    private function persistFieldRecords(string $method,array $records,array $rows,int $actor,bool $write):array{
        $c=$records[0]['contexto']['comunes'];
        $pdo=$this->db->connection();
        $needsRef=$c['referencia']!=='sin_referencia';$lock=$write||$pdo->inTransaction();
        if(($write||$needsRef)&&($c['ot_id']===null||$c['material_id']===null))throw new InvalidArgumentException('Selecciona OT y material existentes');
        if(!$write&&!$needsRef)return ['controles'=>$records,'guardado'=>false];
        if($write){
            $catalogNames=['S35'=>'Absorción de terreno (sanitaria)','S36'=>'Penetrómetro instrumental (procedimiento por confirmar)','S37'=>'Espesor de carpetas','S38'=>'Condición de filtro'];
            if(isset($catalogNames[$method])){
                $q=$pdo->prepare("SELECT nombre,familia FROM lab_ensayos_catalogo WHERE codigo=?");$q->execute([$method]);$catalog=$q->fetch();
                if(!$catalog||$catalog['nombre']!==$catalogNames[$method]||$catalog['familia']!=='Terreno')throw new RuntimeException('Aplicar catálogo '.$method.' en pruebas o revisar conflicto de código',409);
            }
            $count=(int)$pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('lab_materiales','lab_material_detalle','lab_tipos_material','lab_puntos_control','lab_ejecuciones','lab_resultados','lab_form_envios','ot_ordenes','ot_obra_vinculos') AND ENGINE='InnoDB'")->fetchColumn();
            if($count!==9)throw new RuntimeException('Esquema de terreno no preparado',409);
            $pdo->beginTransaction();
        }
        try{
            $q=$pdo->prepare("SELECT m.id,m.nombre,m.obra_id,d.identificacion,d.procedencia,d.proveedor,t.nombre AS tipo FROM lab_materiales m LEFT JOIN lab_material_detalle d ON d.material_id=m.id LEFT JOIN lab_tipos_material t ON t.id=d.tipo_id JOIN ot_obra_vinculos v ON v.obra_id=m.obra_id JOIN ot_ordenes o ON o.id=v.ot_id WHERE m.id=? AND o.id=? AND o.estado<>'cancelada'".($lock?' FOR UPDATE':''));
            $q->execute([(int)$c['material_id'],(int)$c['ot_id']]);$mat=$q->fetch();if(!$mat)throw new InvalidArgumentException('Material y OT no corresponden a la misma obra activa');
            $sources=[];$reviewedSources=[];
            foreach($records as $i=>&$r){
                $p=$r['contexto']['punto'];$r['contexto']['material']=['id'=>(int)$mat['id'],'nombre'=>$mat['nombre'],'obra_id'=>(int)$mat['obra_id'],'identificacion'=>$mat['identificacion'],'tipo'=>$mat['tipo'],'procedencia'=>$mat['procedencia'],'proveedor'=>$mat['proveedor']];
                $dry=$r['resultados']['dcs_kg_m3']??null;$material=(int)$mat['id'];
                if(in_array($c['referencia'],['proctor_revisado','relativa_revisada','proctor_externo','relativa_externa'],true)){
                    $id=(int)$p['referencia_revisada_id'];$refMethod=in_array($c['referencia'],['proctor_revisado','proctor_externo'],true)?'proctor':'relativa';
                    $ref=$reviewedSources[$id]??=$this->fieldReferenceByMode($c['referencia'],$id,$lock);
                    if($ref['material_id']!==$material||$ref['metodo']!==$refMethod)throw new InvalidArgumentException('Referencia revisada de otro material o método');
                    $r['referencia_revisada']=$ref;
                    $r['fuentes']=$ref['fuentes']??[];
                    if($refMethod==='proctor'){
                        $dmcs=$ref['valores']['dmcs_kg_m3'];$r['resultados']['dmcs_kg_m3']=$dmcs;$r['resultados']['compactacion_pct']=100*$dry/$dmcs;
                    }else{
                        $min=$ref['valores']['dmin_kg_m3'];$max=$ref['valores']['dmax_kg_m3'];$dr=TechnicalForm::relativeDensity($min,$max,$dry);
                        $r['resultados']['dmin_kg_m3']=$min;$r['resultados']['dmax_kg_m3']=$max;$r['resultados']['densidad_relativa_pct']=$dr['densidad_relativa_pct'];$r['avisos']=array_merge($r['avisos'],$dr['avisos']);
                    }
                    $r['avisos'][]='Referencia revisada solo en piloto; aplicabilidad declarada por operador, sin autorización oficial.';
                }elseif($c['referencia']==='proctor'){
                    $id=(int)$p['proctor_id'];$src=$sources[$id]??=$this->fieldSource($material,$id,['S09'=>[TechnicalForm::PN,'dmcs'],'S10'=>[TechnicalForm::PM,'dmcs']]);
                    if($src['valor']<=0)throw new InvalidArgumentException('DMCS inválida');
                    $r['fuentes']=['proctor'=>$src];$r['resultados']['dmcs_kg_m3']=$src['valor'];$r['resultados']['compactacion_pct']=100*$dry/$src['valor'];
                }elseif($c['referencia']==='relativa'){
                    // No reutilizar caché entre tipos: validar cada referencia por código.
                    $min=$this->fieldSource($material,(int)$p['dmin_id'],['S11'=>[TechnicalForm::DMIN,'dmin']]);
                    $max=$this->fieldSource($material,(int)$p['dmax_id'],['S12'=>[TechnicalForm::DMAX,'dmax']]);
                    if($min['muestra_id']!==$max['muestra_id'])throw new InvalidArgumentException('Densidades extremas deben corresponder a la misma muestra');
                    $dr=TechnicalForm::relativeDensity($min['valor'],$max['valor'],$dry);
                    $r['fuentes']=['minima'=>$min,'maxima'=>$max];$r['resultados']['dmin_kg_m3']=$min['valor'];$r['resultados']['dmax_kg_m3']=$max['valor'];$r['resultados']['densidad_relativa_pct']=$dr['densidad_relativa_pct'];$r['avisos']=array_merge($r['avisos'],$dr['avisos']);
                }
                if(in_array($method,['S14','S15'],true))$r['avisos'][]='Resultado piloto; referencia y aplicabilidad no aprobadas. No constituye aceptación de compactación.';
                if(!$write)continue;
                $uuid=$rows[$i]['client_uuid']??null;
                if(!is_string($uuid)||!preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$uuid))throw new InvalidArgumentException('Identificador de envío inválido');
                $json=json_encode($r,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
                $hash=hash('sha256',$json);
                $q=$pdo->prepare('INSERT INTO lab_form_envios(actor_id,client_uuid,request_hash) VALUES(?,?,?) ON DUPLICATE KEY UPDATE client_uuid=client_uuid');$q->execute([$actor,$uuid,$hash]);
                $q=$pdo->prepare('SELECT request_hash,resultado_id FROM lab_form_envios WHERE actor_id=? AND client_uuid=? FOR UPDATE');$q->execute([$actor,$uuid]);$sent=$q->fetch();
                if(!hash_equals($sent['request_hash'],$hash))throw new RuntimeException('Identificador ya utilizado con otros datos',409);
                if($sent['resultado_id']!==null){$r['id']=(int)$sent['resultado_id'];$r['repetido']=true;continue;}
                $q=$pdo->prepare('SELECT id FROM lab_puntos_control WHERE ot_id=? AND codigo=? FOR UPDATE');$q->execute([(int)$c['ot_id'],$p['codigo']]);
                if($q->fetchColumn())throw new RuntimeException('Código de control ya existe en la OT: '.$p['codigo'],409);
                $q=$pdo->prepare('INSERT INTO lab_puntos_control(material_id,ot_id,codigo,creado_por) VALUES(?,?,?,?)');$q->execute([$material,(int)$c['ot_id'],$p['codigo'],$actor]);$point=(int)$pdo->lastInsertId();
                $q=$pdo->prepare('INSERT INTO lab_ejecuciones(muestra_id,punto_id,ensayo_codigo,fecha,creado_por) VALUES(NULL,?,?,?,?)');$q->execute([$point,$method,$c['fecha'],$actor]);$execution=(int)$pdo->lastInsertId();
                $q=$pdo->prepare('INSERT INTO lab_resultados(ejecucion_id,version,creado_por) VALUES(?,1,?)');$q->execute([$execution,$actor]);$id=(int)$pdo->lastInsertId();
                $q=$pdo->prepare('UPDATE lab_resultados SET datos=? WHERE id=?');$q->execute([$this->db->reportCrypto()->encryptBytes($id,$json,'lab_resultado'),$id]);
                $q=$pdo->prepare('UPDATE lab_form_envios SET resultado_id=? WHERE actor_id=? AND client_uuid=?');$q->execute([$id,$actor,$uuid]);$r['id']=$id;$r['repetido']=false;
            }unset($r);
            if($write)$pdo->commit();
            return ['controles'=>$records,'guardado'=>$write];
        }catch(\Throwable $e){if($write&&$pdo->inTransaction())$pdo->rollBack();throw $e;}
    }
    public function waterResults(int $ot):array{
        $q=$this->db->connection()->prepare("SELECT r.id,r.version,r.datos,e.ensayo_codigo FROM lab_resultados r JOIN lab_ejecuciones e ON e.id=r.ejecucion_id JOIN lab_puntos_control p ON p.id=e.punto_id WHERE p.ot_id=? AND r.estado='borrador' AND e.ensayo_codigo IN ('S17','S35','S18','S36','S37','S38') ORDER BY r.id DESC LIMIT 100");
        $q->execute([$ot]);$out=[];
        foreach($q->fetchAll() as $row){
            if(!is_string($row['datos'])||!\Demo\Core\ReportCrypto::isEncrypted($row['datos']))continue;
            $v=json_decode($this->db->reportCrypto()->decryptBytes((int)$row['id'],$row['datos'],'lab_resultado'),true,512,JSON_THROW_ON_ERROR);
            $suffix=in_array($row['ensayo_codigo'],['S17','S35'],true)?'-hidraulica-piloto-v1':'-complementario-piloto-v1';
            if(($v['definicion_id']??null)!==$row['ensayo_codigo'].$suffix)continue;
            $out[]=$v+['id'=>(int)$row['id'],'version'=>(int)$row['version']];
        }return $out;
    }
    public function fieldResults(int $ot):array{
        $q=$this->db->connection()->prepare("SELECT r.id,r.version,r.datos,e.ensayo_codigo,p.codigo FROM lab_resultados r JOIN lab_ejecuciones e ON e.id=r.ejecucion_id JOIN lab_puntos_control p ON p.id=e.punto_id WHERE p.ot_id=? AND r.estado='borrador' AND e.ensayo_codigo IN ('S14','S15') ORDER BY r.id DESC LIMIT 200");
        $q->execute([$ot]);$out=[];
        foreach($q->fetchAll() as $row){
            if(!is_string($row['datos'])||!\Demo\Core\ReportCrypto::isEncrypted($row['datos']))continue;
            $v=json_decode($this->db->reportCrypto()->decryptBytes((int)$row['id'],$row['datos'],'lab_resultado'),true,512,JSON_THROW_ON_ERROR);
            if(($v['definicion_id']??null)!==$row['ensayo_codigo'].'-campo-piloto-v1')continue;
            $out[]=$v+['id'=>(int)$row['id'],'version'=>(int)$row['version']];
        }
        return $out;
    }


    public function saveExploration(array $input,int $actor,string $uuid):array {
        if(!preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$uuid))throw new InvalidArgumentException('Identificador inválido');
        $v=TechnicalForm::exploration($input);$c=$v['mediciones']['campos'];$ot=$c['ot_id'];
        if($ot===null)throw new InvalidArgumentException('Guardar exploración requiere OT existente');
        $pdo=$this->db->connection();
        $count=(int)$pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('lab_exploraciones','lab_exploracion_muestras','lab_muestras','lab_materiales','ot_ordenes','ot_obra_vinculos','obras') AND ENGINE='InnoDB'")->fetchColumn();
        if($count!==7)throw new RuntimeException('Esquema de exploración no preparado; aplicar migración CL-010 en pruebas',409);
        $json=json_encode($v,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);$hash=hash('sha256',$json);
        $pdo->beginTransaction();
        try{
            $q=$pdo->prepare("SELECT v.obra_id FROM ot_ordenes o JOIN ot_obra_vinculos v ON v.ot_id=o.id WHERE o.id=? AND o.estado<>'cancelada' FOR UPDATE");
            $q->execute([(int)$ot]);$obra=$q->fetchColumn();if(!$obra)throw new InvalidArgumentException('OT sin obra activa');
            $q=$pdo->prepare('SELECT id,request_hash FROM lab_exploraciones WHERE actor_id=? AND client_uuid=? FOR UPDATE');$q->execute([$actor,$uuid]);$sent=$q->fetch();
            if($sent){
                if(!hash_equals($sent['request_hash'],$hash))throw new RuntimeException('Identificador utilizado con datos distintos',409);
                $pdo->commit();return ['id'=>(int)$sent['id'],'repetido'=>true];
            }
            $q=$pdo->prepare('SELECT id FROM lab_exploraciones WHERE ot_id=? AND codigo=? FOR UPDATE');$q->execute([(int)$ot,$c['codigo']]);
            if($q->fetchColumn())throw new RuntimeException('Código de calicata ya registrado en OT',409);
            $q=$pdo->prepare('INSERT INTO lab_exploraciones(ot_id,obra_id,codigo,fecha,actor_id,client_uuid,request_hash) VALUES(?,?,?,?,?,?,?)');
            $q->execute([(int)$ot,(int)$obra,$c['codigo'],$c['fecha'],$actor,$uuid,$hash]);$id=(int)$pdo->lastInsertId();
            $sources=[];
            foreach($v['mediciones']['tablas']['muestras'] as $m){
                if($m['muestra_id']===null)continue;
                $q=$pdo->prepare('SELECT m.id,m.codigo,m.fecha,m.material_id,l.nombre FROM lab_muestras m JOIN lab_materiales l ON l.id=m.material_id WHERE m.id=? AND l.obra_id=? FOR UPDATE');
                $q->execute([(int)$m['muestra_id'],(int)$obra]);$sample=$q->fetch();
                if(!$sample||$sample['codigo']!==$m['codigo'])throw new InvalidArgumentException('Muestra de otra obra, inexistente o código no coincide: '.$m['codigo']);
                $q=$pdo->prepare('SELECT exploracion_id FROM lab_exploracion_muestras WHERE muestra_id=? FOR UPDATE');$q->execute([(int)$sample['id']]);
                if($q->fetchColumn())throw new RuntimeException('Muestra ya vinculada a otra exploración',409);
                $q=$pdo->prepare('INSERT INTO lab_exploracion_muestras(exploracion_id,muestra_id,estrato_codigo) VALUES(?,?,?)');$q->execute([$id,(int)$sample['id'],$m['estrato']]);
                $sources[]=['muestra_id'=>(int)$sample['id'],'codigo'=>$sample['codigo'],'estrato'=>$m['estrato'],'material_id'=>(int)$sample['material_id'],'material'=>$sample['nombre']];
            }
            $v['obra_id']=(int)$obra;$v['muestras_vinculadas']=$sources;
            $enc=$this->db->reportCrypto()->encryptBytes($id,json_encode($v,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),'lab_exploracion');
            $q=$pdo->prepare('UPDATE lab_exploraciones SET datos=? WHERE id=?');$q->execute([$enc,$id]);
            $pdo->commit();return ['id'=>$id,'repetido'=>false];
        }catch(\Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }
    public function explorationResults(int $ot):array {
        $q=$this->db->connection()->prepare("SELECT id,version,datos FROM lab_exploraciones WHERE ot_id=? AND estado='borrador' ORDER BY id DESC LIMIT 100");
        $q->execute([$ot]);$out=[];
        foreach($q->fetchAll() as $r){$v=json_decode($this->db->reportCrypto()->decryptBytes((int)$r['id'],$r['datos'],'lab_exploracion'),true,512,JSON_THROW_ON_ERROR);$out[]=$v+['id'=>(int)$r['id'],'version'=>(int)$r['version']];}
        return $out;
    }



    public static function competenceCodes():array{
        return ['S01','S02','S03','S04','S09','S10','S11','S12','S13','S14','S15','S16','S17','S18','S35','S36','S37','S38','REF_PROCTOR','REF_RELATIVA','EXT_PROCTOR','EXT_RELATIVA'];
    }
    private function competenceReady():void{
        $q=$this->db->connection()->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('usuarios','usuario_perfiles','lab_competencias_piloto') AND ENGINE='InnoDB'");
        if((int)$q->fetchColumn()!==3)throw new RuntimeException('Aplicar migración CL-011.4 en copia de pruebas',409);
    }
    private function technicalUser(int $id,bool $lock=false):array{
        $q=$this->db->connection()->prepare('SELECT u.id,u.activo,p.rol,p.version_credenciales FROM usuarios u JOIN usuario_perfiles p ON p.usuario_id=u.id WHERE u.id=?'.($lock?' FOR UPDATE':''));
        $q->execute([$id]);$r=$q->fetch();
        if(!$r)throw new InvalidArgumentException('Usuario con perfil inexistente');
        return $r;
    }
    private function lastCompetence(int $user,string $code,bool $lock=false):array|false{
        $q=$this->db->connection()->prepare('SELECT * FROM lab_competencias_piloto WHERE usuario_id=? AND codigo=? ORDER BY id DESC LIMIT 1'.($lock?' FOR UPDATE':''));
        $q->execute([$user,$code]);return $q->fetch();
    }
    private function competenceEvidence(array $row):array{
        $v=json_decode($this->db->reportCrypto()->decryptBytes((int)$row['id'],$row['datos'],'lab_competencia_piloto'),true,512,JSON_THROW_ON_ERROR);
        foreach(['usuario_id','actor_id'] as $k)if(($v[$k]??null)!==(int)$row[$k])throw new RuntimeException('Competencia inconsistente',409);
        foreach(['codigo','accion','rol_objetivo','vigente_hasta'] as $k)if(($v[$k]??null)!==$row[$k])throw new RuntimeException('Competencia inconsistente',409);
        return $v;
    }
    private function competenceIsActive(array $user,array $row,array $evidence):bool{
        return (int)$user['activo']===1&&in_array($user['rol'],['administrador','laboratorista'],true)&&$row['rol_objetivo']===$user['rol']&&
            $row['accion']==='otorgada'&&$row['vigente_hasta']>=gmdate('Y-m-d')&&($evidence['version_credenciales']??null)===(int)$user['version_credenciales'];
    }
    public function requireCompetence(int $actor,string $code):array{
        $this->competenceReady();
        if(!in_array($code,self::competenceCodes(),true))throw new RuntimeException('Competencia técnica no definida',403);
        $lock=$this->db->connection()->inTransaction();$u=$this->technicalUser($actor,$lock);
        $row=$this->lastCompetence($actor,$code,$lock);
        if(!$row)throw new RuntimeException('No tienes autorización piloto para '.$code,403);
        $e=$this->competenceEvidence($row);
        if(!$this->competenceIsActive($u,$row,$e))throw new RuntimeException('Autorización piloto no vigente para '.$code,403);
        return ['competencia_id'=>(int)$row['id'],'codigo'=>$code,'vigente_hasta'=>$row['vigente_hasta'],'usuario_id'=>$actor,'rol'=>$u['rol']];
    }
    public function changeCompetence(int $actor,int $target,string $code,string $action,?string $expiry,string $note):array{
        $this->competenceReady();$note=self::reviewNote($note);
        if($actor===$target||!in_array($code,self::competenceCodes(),true)||!in_array($action,['otorgada','revocada'],true))throw new InvalidArgumentException('No se permite autoasignar competencias; selecciona usuario y código válidos');
        if($action==='otorgada'){
            $d=is_string($expiry)?\DateTimeImmutable::createFromFormat('!Y-m-d',$expiry):false;
            if(!$d||$d->format('Y-m-d')!==$expiry||$expiry<gmdate('Y-m-d')||$expiry>gmdate('Y-m-d',strtotime('+1 year')))throw new InvalidArgumentException('Vigencia entre hoy UTC y un año');
        }elseif($expiry!==null)throw new InvalidArgumentException('Revocación sin fecha de vigencia');
        $p=$this->db->connection();$p->beginTransaction();
        try{
            // Orden de bloqueo estable para dos administradores concurrentes.
            $ids=[$actor,$target];sort($ids,SORT_NUMERIC);$users=[];foreach($ids as $id)$users[$id]=$this->technicalUser($id,true);
            if((int)$users[$actor]['activo']!==1||$users[$actor]['rol']!=='administrador')throw new RuntimeException('Solo administrador activo gestiona competencias',403);
            $u=$users[$target];$prev=$this->lastCompetence($target,$code,true);
            if($action==='otorgada'&&((int)$u['activo']!==1||!in_array($u['rol'],['administrador','laboratorista'],true)))throw new InvalidArgumentException('Solo administrador o laboratorista activo puede recibir competencia');
            if($action==='revocada'&&(!$prev||$prev['accion']!=='otorgada'))throw new RuntimeException('No hay competencia otorgada para revocar',409);
            $role=$action==='otorgada'?$u['rol']:$prev['rol_objetivo'];
            $q=$p->prepare('INSERT INTO lab_competencias_piloto(usuario_id,codigo,accion,rol_objetivo,vigente_hasta,actor_id) VALUES(?,?,?,?,?,?)');
            $q->execute([$target,$code,$action,$role,$expiry,$actor]);$id=(int)$p->lastInsertId();
            $e=['usuario_id'=>$target,'codigo'=>$code,'accion'=>$action,'rol_objetivo'=>$role,'vigente_hasta'=>$expiry,'actor_id'=>$actor,'version_credenciales'=>(int)$u['version_credenciales'],'nota'=>$note,'alcance'=>'solo_pruebas'];
            $q=$p->prepare('UPDATE lab_competencias_piloto SET datos=? WHERE id=?');$q->execute([$this->db->reportCrypto()->encryptBytes($id,json_encode($e,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),'lab_competencia_piloto'),$id]);
            $p->commit();return ['id'=>$id,'accion'=>$action,'codigo'=>$code,'emision_oficial'=>false];
        }catch(\Throwable $e){if($p->inTransaction())$p->rollBack();throw $e;}
    }
    public function competenceStatus(int $user):array{
        $this->competenceReady();$u=$this->technicalUser($user);$out=[];
        foreach(self::competenceCodes() as $code){
            $r=$this->lastCompetence($user,$code);if(!$r)continue;$e=$this->competenceEvidence($r);
            $out[]=['id'=>(int)$r['id'],'codigo'=>$code,'accion'=>$r['accion'],'vigente_hasta'=>$r['vigente_hasta'],'vigente'=>$this->competenceIsActive($u,$r,$e),'actor_id'=>(int)$r['actor_id'],'fecha'=>$r['creado_el'],'nota'=>$e['nota']];
        }
        return ['usuario_id'=>$user,'rol'=>$u['rol'],'activo'=>(int)$u['activo']===1,'competencias'=>$out,'codigos'=>self::competenceCodes(),'emision_oficial'=>false];
    }
    public function competenceHistory(int $user,string $code):array{
        $this->competenceReady();if(!in_array($code,self::competenceCodes(),true))throw new InvalidArgumentException('Código inválido');
        $q=$this->db->connection()->prepare('SELECT * FROM lab_competencias_piloto WHERE usuario_id=? AND codigo=? ORDER BY id DESC LIMIT 100');$q->execute([$user,$code]);$out=[];
        foreach($q->fetchAll() as $row)$out[]=$this->competenceEvidence($row)+['id'=>(int)$row['id'],'fecha'=>$row['creado_el']];
        return ['historial'=>$out,'limite'=>100];
    }

    private function reviewReady():void{
        $p=$this->db->connection();
        $count=(int)$p->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('lab_resultados','lab_ejecuciones','lab_exploraciones','lab_revision_piloto','lab_referencia_piloto','lab_muestras','lab_materiales') AND ENGINE='InnoDB'")->fetchColumn();
        if($count!==7)throw new RuntimeException('Aplicar migración CL-011 en base aislada de pruebas',409);
    }
    private function reviewRecord(string $kind,int $id,bool $lock=false):array{
        $p=$this->db->connection();
        if($kind==='resultado'){
            $sql="SELECT r.id,r.version,r.estado,r.creado_por AS autor,r.datos,r.ejecucion_id,e.muestra_id,e.punto_id,e.ensayo_codigo FROM lab_resultados r JOIN lab_ejecuciones e ON e.id=r.ejecucion_id WHERE r.id=?";
            $purpose='lab_resultado';$column='resultado_id';
        }elseif($kind==='exploracion'){
            $sql="SELECT id,version,estado,actor_id AS autor,datos FROM lab_exploraciones WHERE id=?";
            $purpose='lab_exploracion';$column='exploracion_id';
        }else throw new InvalidArgumentException('Tipo de registro inválido');
        $q=$p->prepare($sql.($lock?' FOR UPDATE':''));$q->execute([$id]);$r=$q->fetch();
        if(!$r||!is_string($r['datos'])||!\Demo\Core\ReportCrypto::isEncrypted($r['datos']))throw new InvalidArgumentException('Registro técnico inexistente');
        $plain=$this->db->reportCrypto()->decryptBytes($id,$r['datos'],$purpose);$v=json_decode($plain,true,512,JSON_THROW_ON_ERROR);
        if(($v['alcance']??null)!=='piloto_no_validado'||($v['version_payload']??null)!==2)throw new InvalidArgumentException('Solo registros del motor técnico piloto');
        $q=$p->prepare("SELECT id,accion,actor_id,contenido_hash,datos,creado_el FROM lab_revision_piloto WHERE $column=? ORDER BY id DESC");$q->execute([$id]);$history=[];
        foreach($q->fetchAll() as $h){
            $h['detalle']=json_decode($this->db->reportCrypto()->decryptBytes((int)$h['id'],$h['datos'],'lab_revision_piloto'),true,512,JSON_THROW_ON_ERROR);
            unset($h['datos']);$history[]=$h;
        }
        $hash=hash('sha256',$plain);
        $state=$history[0]['accion']??'borrador';
        if($state==='nueva_version')$state='borrador';
        if($history&&$history[0]['contenido_hash']!==$hash)throw new RuntimeException('Contenido modificado fuera del flujo de revisión',409);
        unset($r['datos']);
        return ['tipo'=>$kind,'registro'=>$r,'contenido'=>$v,'hash'=>$hash,'revision'=>$state,'historial'=>$history,'emision_oficial'=>false];
    }
    public function reviewDetail(string $kind,int $id):array{
        $this->reviewReady();$r=$this->reviewRecord($kind,$id);return $r+['dependencias'=>$this->dependencyStatus($r,false)];
    }
    private function reviewEvent(string $kind,int $id,string $action,int $actor,string $hash,array $detail):int{
        $p=$this->db->connection();$q=$p->prepare('INSERT INTO lab_revision_piloto(resultado_id,exploracion_id,accion,actor_id,contenido_hash) VALUES(?,?,?,?,?)');
        $q->execute([$kind==='resultado'?$id:null,$kind==='exploracion'?$id:null,$action,$actor,$hash]);$event=(int)$p->lastInsertId();
        $q=$p->prepare('UPDATE lab_revision_piloto SET datos=? WHERE id=?');
        $q->execute([$this->db->reportCrypto()->encryptBytes($event,json_encode($detail,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),'lab_revision_piloto'),$event]);
        return $event;
    }
    private static function reviewNote(string $note):string{
        $note=trim($note);if($note===''||mb_strlen($note)>2000)throw new InvalidArgumentException('Indica motivo o evidencia de revisión (máx. 2000 caracteres)');
        return $note;
    }
    public function reviewAction(string $kind,int $id,int $actor,string $action,string $expected,string $note,bool $confirmed=false):array{
        $this->reviewReady();$note=self::reviewNote($note);$p=$this->db->connection();$p->beginTransaction();
        try{
            $r=$this->reviewRecord($kind,$id,true);
            if($r['registro']['estado']!=='borrador'||!hash_equals($r['hash'],$expected))throw new RuntimeException('Registro no vigente o cambió desde la consulta',409);
            $state=$r['revision'];$author=(int)$r['registro']['autor'];$competence=null;$requestedAction=$action;
            if($action==='solicitado'){
                if($state!=='borrador'||$actor!==$author)throw new RuntimeException('Solo autor puede solicitar revisión de borrador',409);
            }elseif(in_array($action,['devuelto','aprobado_piloto','reabrir'],true)){
                if(($action==='reabrir'?$state!=='aprobado_piloto':$state!=='solicitado')||$actor===$author)throw new RuntimeException('Requiere solicitud y segundo usuario diferente del autor',409);
                $competence=$this->requireCompetence($actor,$kind==='exploracion'?'S16':$r['registro']['ensayo_codigo']);
                if($action==='reabrir')$action='devuelto';
                if($action==='aprobado_piloto'&&(!$confirmed||($r['contenido']['requiere_repeticion']??false)===true))throw new InvalidArgumentException('Confirma revisión o resuelve repetición pendiente');
                if($action==='aprobado_piloto'&&$kind==='resultado'){
                    $status=$this->dependencyStatus($r,true);
                    if($status['estado']!=='vigente')throw new RuntimeException('No puede aprobarse: '.$status['motivo'],409);
                }
            }else throw new InvalidArgumentException('Acción no admitida');
            $event=$this->reviewEvent($kind,$id,$action,$actor,$r['hash'],['nota'=>$note,'revision_confirmada'=>$confirmed,'competencia'=>$competence,'accion_solicitada'=>$requestedAction,'alcance'=>'solo_pruebas']);
            $p->commit();return ['evento_id'=>$event,'revision'=>$action,'emision_oficial'=>false];
        }catch(\Throwable $e){if($p->inTransaction())$p->rollBack();throw $e;}
    }
    public function correctSample(int $id,int $actor,string $expected,string $note,array $input):array{
        $this->reviewReady();$note=self::reviewNote($note);$p=$this->db->connection();$p->beginTransaction();
        try{
            $r=$this->reviewRecord('resultado',$id,true);$old=$r['registro'];$def=$r['contenido']['definicion_id'];
            if($old['estado']!=='borrador'||$r['revision']!=='devuelto'||(int)$old['autor']!==$actor||!hash_equals($r['hash'],$expected))throw new RuntimeException('Solo autor corrige versión devuelta vigente',409);
            if(!$old['muestra_id']||!in_array($def,[TechnicalForm::ID,TechnicalForm::GRAN,TechnicalForm::LL,TechnicalForm::LP,TechnicalForm::PN,TechnicalForm::PM,TechnicalForm::DMIN,TechnicalForm::DMAX],true))throw new InvalidArgumentException('Corrección de este método pendiente; conservar registro y escalar');
            // No cambiar una versión que ya fue vinculada a estudios o referencias del flujo legado.
            $q=$p->prepare('SELECT resultado_id FROM lab_estudio_resultados WHERE resultado_id=? UNION ALL SELECT resultado_id FROM lab_referencia_resultados WHERE resultado_id=?');$q->execute([$id,$id]);
            if($q->fetchColumn())throw new RuntimeException('Resultado vinculado a estudio; revisar dependencias antes de corregir',409);
            // Las versiones sustituidas dejan de ser elegibles; los dependientes conservan su instantánea y requieren nueva revisión.
            $v=TechnicalForm::calculate($def,$input);
            $q=$p->prepare('SELECT MAX(version) FROM lab_resultados WHERE ejecucion_id=?');$q->execute([(int)$old['ejecucion_id']]);$version=(int)$q->fetchColumn()+1;
            if($version!==(int)$old['version']+1)throw new RuntimeException('Existe versión posterior',409);
            $q=$p->prepare('INSERT INTO lab_resultados(ejecucion_id,version,creado_por) VALUES(?,?,?)');$q->execute([(int)$old['ejecucion_id'],$version,$actor]);$new=(int)$p->lastInsertId();
            $v['correccion_de']=['resultado_id'=>$id,'version'=>(int)$old['version'],'hash'=>$r['hash']];
            $json=json_encode($v,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
            $q=$p->prepare('UPDATE lab_resultados SET datos=? WHERE id=?');$q->execute([$this->db->reportCrypto()->encryptBytes($new,$json,'lab_resultado'),$new]);
            $q=$p->prepare("UPDATE lab_resultados SET estado='reemplazado' WHERE id=?");$q->execute([$id]);
            $this->reviewEvent('resultado',$id,'corregido',$actor,$r['hash'],['nota'=>$note,'nueva_version_id'=>$new]);
            $this->reviewEvent('resultado',$new,'nueva_version',$actor,hash('sha256',$json),['nota'=>$note,'version_anterior_id'=>$id]);
            $p->commit();return ['id'=>$new,'version'=>$version,'anterior_id'=>$id,'emision_oficial'=>false];
        }catch(\Throwable $e){if($p->inTransaction())$p->rollBack();throw $e;}
    }
    private function reviewedDensity(int $id,array $allowed,bool $lock):array{
        $r=$this->reviewRecord('resultado',$id,$lock);$m=$r['registro'];$v=$r['contenido'];$entry=$allowed[$m['ensayo_codigo']]??null;
        if(!$entry||$m['estado']!=='borrador'||$r['revision']!=='aprobado_piloto'||!$m['muestra_id']||($v['definicion_id']??null)!==$entry[0]||($v['requiere_repeticion']??true)!==false||!is_numeric($v['resultados'][$entry[1]]??null))
            throw new InvalidArgumentException('Fuente de compactación no revisada o incompatible');
        $value=(float)$v['resultados'][$entry[1]];if(!is_finite($value)||$value<=0||$value>4000)throw new InvalidArgumentException('Densidad inválida');
        return ['resultado_id'=>$id,'version'=>(int)$m['version'],'muestra_id'=>(int)$m['muestra_id'],'codigo'=>$m['ensayo_codigo'],'valor_kg_m3'=>$value,'hash'=>$r['hash'],'evento_revision_id'=>(int)$r['historial'][0]['id']];
    }
    public function createPilotReference(int $actor,string $method,int $first,?int $second,string $note):array{
        $this->reviewReady();$note=self::reviewNote($note);$p=$this->db->connection();$p->beginTransaction();
        try{
            if(!in_array($method,['proctor','relativa'],true))throw new InvalidArgumentException('Método inválido');
            $competence=$this->requireCompetence($actor,$method==='proctor'?'REF_PROCTOR':'REF_RELATIVA');
            if($method==='proctor'&&$second===null){
                $a=$this->reviewedDensity($first,['S09'=>[TechnicalForm::PN,'dmcs'],'S10'=>[TechnicalForm::PM,'dmcs']],true);$sources=[$a];$values=['dmcs_kg_m3'=>$a['valor_kg_m3']];
            }elseif($method==='relativa'&&$second!==null&&$first!==$second){
                $a=$this->reviewedDensity($first,['S11'=>[TechnicalForm::DMIN,'dmin']],true);$b=$this->reviewedDensity($second,['S12'=>[TechnicalForm::DMAX,'dmax']],true);
                if($a['muestra_id']!==$b['muestra_id']||$a['valor_kg_m3']>=$b['valor_kg_m3'])throw new InvalidArgumentException('Extremos de misma muestra y máxima mayor a mínima requeridos');
                $sources=[$a,$b];$values=['dmin_kg_m3'=>$a['valor_kg_m3'],'dmax_kg_m3'=>$b['valor_kg_m3']];
            }else throw new InvalidArgumentException('Método o selección incompatible');
            $q=$p->prepare('SELECT material_id FROM lab_muestras WHERE id=? FOR UPDATE');$q->execute([$a['muestra_id']]);$material=$q->fetchColumn();
            if(!$material)throw new InvalidArgumentException('Material inexistente');
            // La fuente ya fue revisada por otro usuario. La referencia es una instantánea de prueba, no aprobación oficial.
            $q=$p->prepare('SELECT id FROM lab_referencia_piloto WHERE material_id=? AND metodo=? AND resultado_1=? AND resultado_2 <=> ? FOR UPDATE');
            $q->execute([(int)$material,$method,$first,$second]);$existing=$q->fetchColumn();
            if($existing){$p->commit();return ['id'=>(int)$existing,'repetido'=>true,'emision_oficial'=>false];}
            $q=$p->prepare('INSERT INTO lab_referencia_piloto(material_id,metodo,resultado_1,resultado_2,actor_id) VALUES(?,?,?,?,?)');$q->execute([(int)$material,$method,$first,$second,$actor]);$id=(int)$p->lastInsertId();
            $payload=['alcance'=>'referencia_revisada_piloto','metodo'=>$method,'material_id'=>(int)$material,'fuentes'=>$sources,'valores'=>$values,'nota'=>$note,'competencia_creacion'=>$competence,'emision_oficial'=>false];
            $q=$p->prepare('UPDATE lab_referencia_piloto SET datos=? WHERE id=?');$q->execute([$this->db->reportCrypto()->encryptBytes($id,json_encode($payload,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),'lab_referencia_piloto'),$id]);
            $p->commit();return ['id'=>$id,'repetido'=>false,'emision_oficial'=>false];
        }catch(\Throwable $e){if($p->inTransaction())$p->rollBack();throw $e;}
    }
    public function pilotReference(int $id,bool $lock=false):array{
        $this->reviewReady();$p=$this->db->connection();$q=$p->prepare('SELECT * FROM lab_referencia_piloto WHERE id=?'.($lock?' FOR UPDATE':''));$q->execute([$id]);$row=$q->fetch();
        if(!$row)throw new InvalidArgumentException('Referencia piloto inexistente');
        $this->assertReferenceNotRevoked('propio',$id,$lock);
        $v=json_decode($this->db->reportCrypto()->decryptBytes($id,$row['datos'],'lab_referencia_piloto'),true,512,JSON_THROW_ON_ERROR);
        $method=$row['metodo'];$material=(int)$row['material_id'];
        if(($v['alcance']??null)!=='referencia_revisada_piloto'||($v['metodo']??null)!==$method||($v['material_id']??null)!==$material||($v['emision_oficial']??null)!==false)
            throw new RuntimeException('Referencia inconsistente',409);
        $expected=[(int)$row['resultado_1']];if($row['resultado_2']!==null)$expected[]=(int)$row['resultado_2'];
        if(array_column($v['fuentes'],'resultado_id')!==$expected||count($expected)!==($method==='proctor'?1:2))throw new RuntimeException('Fuentes de referencia inconsistentes',409);
        $allowed=$method==='proctor'?[['S09'=>[TechnicalForm::PN,'dmcs'],'S10'=>[TechnicalForm::PM,'dmcs']]]:[['S11'=>[TechnicalForm::DMIN,'dmin']],['S12'=>[TechnicalForm::DMAX,'dmax']]];
        $sources=[];foreach($expected as $i=>$rid){
            $fresh=$this->reviewedDensity($rid,$allowed[$i],$lock);$stored=$v['fuentes'][$i];
            // JSON may decode a whole-valued float as int. Compare numeric values explicitly.
            if($fresh['resultado_id']!==$stored['resultado_id']||$fresh['version']!==$stored['version']||$fresh['muestra_id']!==$stored['muestra_id']||$fresh['codigo']!==$stored['codigo']||$fresh['valor_kg_m3']!==(float)$stored['valor_kg_m3']||$fresh['hash']!==$stored['hash']||$fresh['evento_revision_id']!==$stored['evento_revision_id'])throw new RuntimeException('Fuente no vigente',409);
            $q=$p->prepare('SELECT material_id FROM lab_muestras WHERE id=?'.($lock?' FOR UPDATE':''));$q->execute([$fresh['muestra_id']]);
            if((int)$q->fetchColumn()!==$material)throw new RuntimeException('Material de fuente cambió',409);
            $sources[]=$fresh;
        }
        if($method==='proctor'){
            if((float)($v['valores']['dmcs_kg_m3']??0)!==$sources[0]['valor_kg_m3'])throw new RuntimeException('DMCS inconsistente',409);
        }else{
            if($sources[0]['muestra_id']!==$sources[1]['muestra_id']||$sources[0]['valor_kg_m3']>=$sources[1]['valor_kg_m3']||
                (float)($v['valores']['dmin_kg_m3']??0)!==$sources[0]['valor_kg_m3']||(float)($v['valores']['dmax_kg_m3']??0)!==$sources[1]['valor_kg_m3'])throw new RuntimeException('Extremos inconsistentes',409);
        }
        return $v+['id'=>$id,'creado_por'=>(int)$row['actor_id'],'creado_el'=>$row['creado_el']];
    }


    private function externalReady():void{
        $this->reviewReady();$p=$this->db->connection();
        $q=$p->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='lab_referencias_externas_piloto' AND ENGINE='InnoDB'");
        if((int)$q->fetchColumn()!==1)throw new RuntimeException('Aplicar migración CL-011.3 en copia de pruebas',409);
    }
    public function createExternalReference(int $actor,array $input):array{
        $this->externalReady();$v=TechnicalForm::externalReferenceData($input);$c=$v['documento_original'];$p=$this->db->connection();
        $key=hash('sha256',json_encode(array_map(static fn($s)=>mb_strtolower($s),[$c['laboratorio'],$c['informe'],$c['version_documento'],$c['muestra'],$c['metodo']]),JSON_THROW_ON_ERROR));
        $json=json_encode($v,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);$hash=hash('sha256',$json);
        $p->beginTransaction();
        try{
            $q=$p->prepare('SELECT id FROM lab_materiales WHERE id=? FOR UPDATE');$q->execute([$v['material_id']]);
            if(!$q->fetchColumn())throw new InvalidArgumentException('Material inexistente');
            $q=$p->prepare('SELECT id,actor_id,contenido_hash FROM lab_referencias_externas_piloto WHERE material_id=? AND documento_clave=? FOR UPDATE');$q->execute([$v['material_id'],$key]);$existing=$q->fetch();
            if($existing){
                if((int)$existing['actor_id']!==$actor||!hash_equals($existing['contenido_hash'],$hash))throw new RuntimeException('Documento ya registrado; consultar registro existente. No sobrescribir versión.',409);
                $p->commit();return ['id'=>(int)$existing['id'],'repetido'=>true,'emision_oficial'=>false];
            }
            $q=$p->prepare('INSERT INTO lab_referencias_externas_piloto(material_id,metodo,documento_clave,contenido_hash,actor_id) VALUES(?,?,?,?,?)');$q->execute([$v['material_id'],$v['metodo'],$key,$hash,$actor]);$id=(int)$p->lastInsertId();
            $q=$p->prepare('UPDATE lab_referencias_externas_piloto SET datos=? WHERE id=?');$q->execute([$this->db->reportCrypto()->encryptBytes($id,$json,'lab_referencia_externa_piloto'),$id]);
            $p->commit();return ['id'=>$id,'repetido'=>false,'emision_oficial'=>false];
        }catch(\Throwable $e){if($p->inTransaction())$p->rollBack();throw $e;}
    }
    public function externalReferenceDetail(int $id,bool $lock=false):array{
        $this->externalReady();$p=$this->db->connection();$q=$p->prepare('SELECT * FROM lab_referencias_externas_piloto WHERE id=?'.($lock?' FOR UPDATE':''));$q->execute([$id]);$r=$q->fetch();
        if(!$r)throw new InvalidArgumentException('Referencia externa inexistente');
        $json=$this->db->reportCrypto()->decryptBytes($id,$r['datos'],'lab_referencia_externa_piloto');
        if(!hash_equals($r['contenido_hash'],hash('sha256',$json)))throw new RuntimeException('Contenido externo inconsistente',409);
        $v=json_decode($json,true,512,JSON_THROW_ON_ERROR);
        if(($v['material_id']??null)!==(int)$r['material_id']||($v['metodo']??null)!==$r['metodo']||($v['origen']??null)!=='externo'||($v['emision_oficial']??null)!==false)throw new RuntimeException('Referencia externa inconsistente',409);
        $review=null;
        if($r['estado']!=='pendiente'){
            $review=json_decode($this->db->reportCrypto()->decryptBytes($id,$r['revision_datos'],'lab_revision_externa_piloto'),true,512,JSON_THROW_ON_ERROR);
            if(($review['estado']??null)!==$r['estado']||($review['revisor_id']??null)!==(int)$r['revisor_id']||($review['contenido_hash']??null)!==$r['contenido_hash']||(int)$r['revisor_id']===(int)$r['actor_id'])throw new RuntimeException('Revisión externa inconsistente',409);
        }
        return $v+['id'=>$id,'estado'=>$r['estado'],'hash'=>$r['contenido_hash'],'creado_por'=>(int)$r['actor_id'],'creado_el'=>$r['creado_el'],'revisado_el'=>$r['revisado_el'],'revision'=>$review];
    }
    public function reviewExternalReference(int $id,int $actor,string $hash,string $decision,string $note,bool $confirmed):array{
        $this->externalReady();$note=self::reviewNote($note);
        if(!in_array($decision,['revisada','rechazada'],true)||($decision==='revisada'&&!$confirmed))throw new InvalidArgumentException('Decisión o confirmación de cotejo inválida');
        $p=$this->db->connection();$p->beginTransaction();
        try{
            $v=$this->externalReferenceDetail($id,true);
            if($v['estado']!=='pendiente'||$v['creado_por']===$actor||!hash_equals($v['hash'],$hash))throw new RuntimeException('Requiere otro usuario y registro pendiente sin cambios',409);
            $competence=$this->requireCompetence($actor,$v['metodo']==='proctor'?'EXT_PROCTOR':'EXT_RELATIVA');
            $review=['estado'=>$decision,'revisor_id'=>$actor,'contenido_hash'=>$hash,'nota'=>$note,'cotejo_declarado'=>$confirmed,'competencia'=>$competence,'alcance'=>'solo_pruebas'];
            $cipher=$this->db->reportCrypto()->encryptBytes($id,json_encode($review,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),'lab_revision_externa_piloto');
            $q=$p->prepare("UPDATE lab_referencias_externas_piloto SET estado=?,revisor_id=?,revision_datos=?,revisado_el=CURRENT_TIMESTAMP WHERE id=? AND estado='pendiente'");$q->execute([$decision,$actor,$cipher,$id]);
            if($q->rowCount()!==1)throw new RuntimeException('Referencia ya revisada',409);
            $p->commit();return ['id'=>$id,'estado'=>$decision,'emision_oficial'=>false];
        }catch(\Throwable $e){if($p->inTransaction())$p->rollBack();throw $e;}
    }
    private function externalReference(int $id,bool $lock=false):array{
        $v=$this->externalReferenceDetail($id,$lock);
        if($v['estado']!=='revisada'||($v['revision']['cotejo_declarado']??false)!==true)throw new InvalidArgumentException('Referencia externa no revisada');
        $this->assertReferenceNotRevoked('externo',$id,$lock);
        return $v;
    }
    private function fieldReferenceByMode(string $mode,int $id,bool $lock=false):array{
        return in_array($mode,['proctor_externo','relativa_externa'],true)?$this->externalReference($id,$lock):$this->pilotReference($id,$lock);
    }

    public function fieldReferenceCandidates(int $ot,int $material,string $method,string $origin='propio'):array{
        $this->reviewReady();
        if(!in_array($method,['proctor','relativa'],true)||!in_array($origin,['propio','externo'],true))throw new InvalidArgumentException('Método u origen de referencia inválido');
        if($origin==='externo')$this->externalReady();
        $p=$this->db->connection();$q=$p->prepare("SELECT m.id FROM lab_materiales m JOIN ot_obra_vinculos v ON v.obra_id=m.obra_id JOIN ot_ordenes o ON o.id=v.ot_id WHERE m.id=? AND o.id=? AND o.estado<>'cancelada'");
        $q->execute([$material,$ot]);if(!$q->fetchColumn())throw new InvalidArgumentException('Material y OT no corresponden a la misma obra activa');
        $sql=$origin==='externo'?"SELECT id FROM lab_referencias_externas_piloto WHERE material_id=? AND metodo=? AND estado='revisada' ORDER BY id DESC LIMIT 100":'SELECT id FROM lab_referencia_piloto WHERE material_id=? AND metodo=? ORDER BY id DESC LIMIT 100';
        $q=$p->prepare($sql);$q->execute([$material,$method]);$out=[];$excluded=0;
        foreach($q->fetchAll() as $row){
            try{$v=$origin==='externo'?$this->externalReference((int)$row['id']):$this->pilotReference((int)$row['id']);}
            catch(InvalidArgumentException $e){$excluded++;continue;}
            catch(RuntimeException $e){if($e->getCode()!==409)throw $e;$excluded++;continue;}
            $out[]=['id'=>$v['id'],'metodo'=>$v['metodo'],'origen'=>$origin,'valores'=>$v['valores'],'fuentes'=>$v['fuentes']??[],'documento'=>$origin==='externo'?array_intersect_key($v['documento_original'],array_flip(['laboratorio','informe','version_documento','muestra','fecha_informe'])):null,'creado_el'=>$v['creado_el']];
        }
        return ['referencias'=>$out,'excluidas'=>$excluded,'limite'=>100,'emision_oficial'=>false];
    }


    private function revocationReady():void{
        $q=$this->db->connection()->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='lab_revocaciones_referencia_piloto' AND ENGINE='InnoDB'");
        if((int)$q->fetchColumn()!==1)throw new RuntimeException('Aplicar migración CL-011.5 en copia de pruebas',409);
    }
    private function assertReferenceNotRevoked(string $origin,int $id,bool $lock):void{
        $this->revocationReady();$col=$origin==='externo'?'externa_id':'referencia_id';
        $q=$this->db->connection()->prepare("SELECT id FROM lab_revocaciones_referencia_piloto WHERE $col=?".($lock?' FOR UPDATE':''));$q->execute([$id]);
        if($q->fetchColumn())throw new RuntimeException('Referencia revocada; requiere otra fuente',409);
    }
    public function revokePilotReference(string $origin,int $id,int $actor,string $note):array{
        $this->revocationReady();$note=self::reviewNote($note);
        if(!in_array($origin,['propio','externo'],true))throw new InvalidArgumentException('Origen inválido');
        $p=$this->db->connection();$p->beginTransaction();
        try{
            // Permite revocar una referencia propia aun si su fuente ya no es vigente.
            $table=$origin==='externo'?'lab_referencias_externas_piloto':'lab_referencia_piloto';
            $q=$p->prepare("SELECT * FROM $table WHERE id=? FOR UPDATE");$q->execute([$id]);$r=$q->fetch();
            if(!$r)throw new InvalidArgumentException('Referencia inexistente');
            if($origin==='externo'&&$r['estado']!=='revisada')throw new InvalidArgumentException('Solo se revocan referencias externas revisadas');
            $this->assertReferenceNotRevoked($origin,$id,true);
            $competence=$this->requireCompetence($actor,($origin==='externo'?'EXT_':'REF_').strtoupper($r['metodo']));
            $q=$p->prepare('INSERT INTO lab_revocaciones_referencia_piloto(referencia_id,externa_id,actor_id) VALUES(?,?,?)');
            $q->execute([$origin==='propio'?$id:null,$origin==='externo'?$id:null,$actor]);$event=(int)$p->lastInsertId();
            $data=['origen'=>$origin,'referencia_id'=>$id,'material_id'=>(int)$r['material_id'],'nota'=>$note,'competencia'=>$competence,'actor_id'=>$actor,'alcance'=>'solo_pruebas'];
            $q=$p->prepare('UPDATE lab_revocaciones_referencia_piloto SET datos=? WHERE id=?');
            $q->execute([$this->db->reportCrypto()->encryptBytes($event,json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),'lab_revocacion_piloto'),$event]);
            $p->commit();return ['id'=>$event,'referencia_id'=>$id,'origen'=>$origin,'revocada'=>true,'emision_oficial'=>false];
        }catch(\Throwable $e){if($p->inTransaction())$p->rollBack();throw $e;}
    }
    private function dependencyStatus(array $r,bool $lock):array{
        $row=$r['registro'];$v=$r['contenido'];$code=$row['ensayo_codigo']??'S16';
        if($row['estado']!=='borrador')return ['estado'=>'historico','motivo'=>'Versión no vigente','emision_oficial'=>false];
        try{
            if(in_array($code,['S14','S15'],true)){
                $snap=$v['referencia_revisada']??null;$mode=$v['contexto']['comunes']['referencia']??'';
                if(!is_array($snap)||!isset($snap['id'])||!in_array($mode,['proctor_revisado','relativa_revisada','proctor_externo','relativa_externa'],true))
                    return ['estado'=>'pendiente','motivo'=>'Falta referencia revisada','emision_oficial'=>false];
                $fresh=$this->fieldReferenceByMode($mode,(int)$snap['id'],$lock);
                if($fresh!==$snap)throw new RuntimeException('Instantánea de referencia cambió',409);
            }elseif($code==='S13'){
                $snap=$v['fuentes']['proctor']??null;
                if(!is_array($snap)||!isset($snap['resultado_id']))return ['estado'=>'pendiente','motivo'=>'Falta fuente Proctor','emision_oficial'=>false];
                $source=$this->reviewRecord('resultado',(int)$snap['resultado_id'],$lock);
                if($source['registro']['estado']!=='borrador'||$source['revision']!=='aprobado_piloto')throw new RuntimeException('Proctor no revisado vigente',409);
                if($this->cbrProctor((int)$row['muestra_id'],(int)$snap['resultado_id'])!==$snap)throw new RuntimeException('Proctor cambió',409);
            }
        }catch(InvalidArgumentException $e){return ['estado'=>'afectado','motivo'=>$e->getMessage(),'emision_oficial'=>false];}
        catch(RuntimeException $e){if($e->getCode()!==409)throw $e;return ['estado'=>'afectado','motivo'=>$e->getMessage(),'emision_oficial'=>false];}
        return ['estado'=>'vigente','motivo'=>'Sin bloqueo de dependencias detectado; no es validación técnica','emision_oficial'=>false];
    }
    // Lee por páginas de hasta 100 resultados candidatos, incluso versiones históricas.
    // No declara búsqueda exhaustiva hasta alcanzar el final de la paginación.
    public function affectedResults(string $origin,int $id,int $after=0):array{
        $this->revocationReady();
        if(!in_array($origin,['resultado','propio','externo'],true)||$after<0)throw new InvalidArgumentException('Origen o cursor inválido');
        $p=$this->db->connection();$sourceIds=[];
        if($origin==='resultado'){
            $q=$p->prepare('SELECT COALESCE(m.material_id,pc.material_id) FROM lab_resultados r JOIN lab_ejecuciones e ON e.id=r.ejecucion_id LEFT JOIN lab_muestras m ON m.id=e.muestra_id LEFT JOIN lab_puntos_control pc ON pc.id=e.punto_id WHERE r.id=?');
            $q->execute([$id]);$material=$q->fetchColumn();$sourceIds=[$id];
        }else{
            $table=$origin==='externo'?'lab_referencias_externas_piloto':'lab_referencia_piloto';
            $q=$p->prepare("SELECT material_id FROM $table WHERE id=?");$q->execute([$id]);$material=$q->fetchColumn();
        }
        if(!$material)throw new InvalidArgumentException('Origen de dependencia inexistente');
        $q=$p->prepare("SELECT r.id,r.version,r.estado,r.datos,e.ensayo_codigo,pc.codigo AS punto,pc.ot_id FROM lab_resultados r JOIN lab_ejecuciones e ON e.id=r.ejecucion_id LEFT JOIN lab_muestras m ON m.id=e.muestra_id LEFT JOIN lab_puntos_control pc ON pc.id=e.punto_id WHERE COALESCE(m.material_id,pc.material_id)=? AND r.id>? AND e.ensayo_codigo IN ('S13','S14','S15') ORDER BY r.id LIMIT 101");
        $q->execute([(int)$material,$after]);$rows=$q->fetchAll();$more=count($rows)>100;$rows=array_slice($rows,0,100);$out=[];$skipped=0;$cursor=$after;
        foreach($rows as $row){
            $cursor=(int)$row['id'];
            if(!is_string($row['datos'])||!\Demo\Core\ReportCrypto::isEncrypted($row['datos'])){$skipped++;continue;}
            $v=json_decode($this->db->reportCrypto()->decryptBytes($cursor,$row['datos'],'lab_resultado'),true,512,JSON_THROW_ON_ERROR);
            if(($v['alcance']??null)!=='piloto_no_validado'){$skipped++;continue;}
            $snap=$v['referencia_revisada']??[];$match=false;
            if($origin==='resultado'){
                foreach($v['fuentes']??[] as $src)if(is_array($src)&&($src['resultado_id']??null)===$id)$match=true;
            }else{
                $actual=($snap['origen']??'propio');
                $match=($snap['id']??null)===$id&&$actual===$origin;
            }
            if(!$match)continue;
            $detail=$this->reviewDetail('resultado',$cursor);
            $out[]=['id'=>$cursor,'version'=>(int)$row['version'],'estado_registro'=>$row['estado'],'ensayo'=>$row['ensayo_codigo'],'punto'=>$row['punto'],'ot_id'=>$row['ot_id'],'revision'=>$detail['revision'],'dependencias'=>$detail['dependencias']];
        }
        return ['resultados'=>$out,'siguiente'=>$more?$cursor:null,'examinados'=>count($rows),'omitidos_no_piloto'=>$skipped,'emision_oficial'=>false];
    }
    public function correctFieldReference(int $id,int $actor,string $expected,string $note,string $mode,int $reference,string $applicability):array{
        $this->revocationReady();$note=self::reviewNote($note);$p=$this->db->connection();$p->beginTransaction();
        try{
            $r=$this->reviewRecord('resultado',$id,true);$old=$r['registro'];$v=$r['contenido'];
            if(!in_array($old['ensayo_codigo'],['S14','S15'],true)||$old['estado']!=='borrador'||$r['revision']!=='devuelto'||(int)$old['autor']!==$actor||!hash_equals($r['hash'],$expected))throw new RuntimeException('Solo autor corrige control de densidad devuelto vigente',409);
            if(!in_array($mode,['proctor_revisado','relativa_revisada','proctor_externo','relativa_externa'],true))throw new InvalidArgumentException('Selecciona una referencia revisada');
            $q=$p->prepare('SELECT resultado_id FROM lab_estudio_resultados WHERE resultado_id=? UNION ALL SELECT resultado_id FROM lab_referencia_resultados WHERE resultado_id=?');$q->execute([$id,$id]);
            if($q->fetchColumn())throw new RuntimeException('Resultado vinculado a estudio legado; revisar manualmente',409);
            $common=$v['contexto']['comunes'];$point=$v['contexto']['punto'];
            foreach(['proctor_id','dmin_id','dmax_id','referencia_revisada_id','aplicabilidad'] as $k){$common[$k]=null;$point[$k]=null;}
            $common['referencia']=$mode;$common['referencia_revisada_id']=$reference;$common['aplicabilidad']=$applicability;
            $new=$this->fieldBatch($old['ensayo_codigo'],$common,[['punto'=>$point,'mediciones'=>$v['mediciones']]],$actor,false)['controles'][0];
            if($new['contexto']['material']['id']!==$v['contexto']['material']['id']||$new['contexto']['material']['obra_id']!==$v['contexto']['material']['obra_id'])throw new RuntimeException('Material u obra cambiaron',409);
            // Mantener mediciones originales y contexto físico; no reescribir datos de origen por cambios de catálogo.
            $new['contexto']['material']=$v['contexto']['material'];
            $q=$p->prepare('SELECT MAX(version) FROM lab_resultados WHERE ejecucion_id=?');$q->execute([(int)$old['ejecucion_id']]);$version=(int)$q->fetchColumn()+1;
            if($version!==(int)$old['version']+1)throw new RuntimeException('Existe versión posterior',409);
            $q=$p->prepare('INSERT INTO lab_resultados(ejecucion_id,version,creado_por) VALUES(?,?,?)');$q->execute([(int)$old['ejecucion_id'],$version,$actor]);$newId=(int)$p->lastInsertId();
            $new['correccion_de']=['resultado_id'=>$id,'version'=>(int)$old['version'],'hash'=>$r['hash']];
            $json=json_encode($new,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
            $q=$p->prepare('UPDATE lab_resultados SET datos=? WHERE id=?');$q->execute([$this->db->reportCrypto()->encryptBytes($newId,$json,'lab_resultado'),$newId]);
            $q=$p->prepare("UPDATE lab_resultados SET estado='reemplazado' WHERE id=?");$q->execute([$id]);
            $this->reviewEvent('resultado',$id,'corregido',$actor,$r['hash'],['nota'=>$note,'nueva_version_id'=>$newId]);
            $this->reviewEvent('resultado',$newId,'nueva_version',$actor,hash('sha256',$json),['nota'=>$note,'version_anterior_id'=>$id]);
            $p->commit();return ['id'=>$newId,'version'=>$version,'anterior_id'=>$id,'emision_oficial'=>false];
        }catch(\Throwable $e){if($p->inTransaction())$p->rollBack();throw $e;}
    }


    // CL-012.1: composición transitoria; no toca informes legados, correlativos ni firmas.
    private function reportOrder(int $ot,bool $lock=false):array{
        $p=$this->db->connection();
        $q=$p->prepare("SELECT o.id,o.numero_ot,o.cliente,o.obra,o.destino,o.comuna,o.estado,v.obra_id,b.empresa_id,e.razon_social FROM ot_ordenes o JOIN ot_obra_vinculos v ON v.ot_id=o.id JOIN obras b ON b.id=v.obra_id JOIN empresas e ON e.id=b.empresa_id WHERE o.id=? AND o.estado<>'cancelada'".($lock?' FOR UPDATE':''));
        $q->execute([$ot]);$row=$q->fetch();
        if(!$row)throw new InvalidArgumentException('OT activa vinculada a empresa y obra requerida');
        return ['ot_id'=>(int)$row['id'],'numero_ot'=>$row['numero_ot'],'cliente_ot'=>$row['cliente'],'obra_ot'=>$row['obra'],'direccion_ot'=>$row['destino'],'comuna_ot'=>$row['comuna'],'obra_id'=>(int)$row['obra_id'],'empresa_id'=>(int)$row['empresa_id'],'empresa_actual'=>$row['razon_social']];
    }
    private function reportDensity(int $id,int $ot,array $header,bool $lock):array{
        $p=$this->db->connection();
        $q=$p->prepare("SELECT r.id,e.id AS ejecucion_id,e.ensayo_codigo,e.fecha,pc.id AS punto_id,pc.codigo,pc.material_id,m.obra_id FROM lab_resultados r JOIN lab_ejecuciones e ON e.id=r.ejecucion_id JOIN lab_puntos_control pc ON pc.id=e.punto_id JOIN lab_materiales m ON m.id=pc.material_id WHERE r.id=? AND pc.ot_id=? AND e.ensayo_codigo IN ('S14','S15')".($lock?' FOR UPDATE':''));
        $q->execute([$id,$ot]);$row=$q->fetch();
        if(!$row||(int)$row['obra_id']!==$header['obra_id'])throw new InvalidArgumentException('Control no pertenece a esta OT/obra');
        $r=$this->reviewRecord('resultado',$id,$lock);$v=$r['contenido'];
        if($r['registro']['estado']!=='borrador'||$r['revision']!=='aprobado_piloto'||($v['requiere_repeticion']??false)===true)
            throw new RuntimeException('Control #'.$id.' no tiene revisión piloto vigente',409);
        $q=$p->prepare('SELECT MAX(version) FROM lab_resultados WHERE ejecucion_id=?');$q->execute([(int)$row['ejecucion_id']]);
        if((int)$q->fetchColumn()!==(int)$r['registro']['version'])throw new RuntimeException('Control #'.$id.' tiene versión posterior',409);
        $dep=$this->dependencyStatus($r,$lock);
        if($dep['estado']!=='vigente')throw new RuntimeException('Control #'.$id.': '.$dep['motivo'],409);
        $ctx=$v['contexto'];$c=$ctx['comunes'];$point=$ctx['punto'];$mat=$ctx['material'];$result=$v['resultados'];$ref=$v['referencia_revisada'];
        if(($v['definicion_id']??null)!==$row['ensayo_codigo'].'-campo-piloto-v1'||(int)$c['ot_id']!==$ot||(int)$mat['id']!==(int)$row['material_id']||(int)$mat['obra_id']!==$header['obra_id']||$point['codigo']!==$row['codigo']||$c['fecha']!==$row['fecha'])
            throw new RuntimeException('Contexto histórico no coincide con control #'.$id,409);
        // No mezclar porcentajes de compactación y densidad relativa.
        $method=$ref['metodo'];
        foreach(['dch_kg_m3','dcs_kg_m3','humedad_pct',$method==='proctor'?'compactacion_pct':'densidad_relativa_pct'] as $k)
            if(!is_numeric($result[$k]??null)||!is_finite((float)$result[$k]))throw new RuntimeException('Resultado incompleto #'.$id,409);
        $review=$r['historial'][0];
        return ['resultado_id'=>$id,'version'=>(int)$r['registro']['version'],'hash'=>$r['hash'],'punto_id'=>(int)$row['punto_id'],'codigo'=>$row['codigo'],'metodo'=>$row['ensayo_codigo'],'fecha'=>$row['fecha'],'contexto'=>$ctx,'resultados'=>$result,
            'referencia'=>['id'=>$ref['id'],'origen'=>$ref['origen']??'propio','metodo'=>$method,'valores'=>$ref['valores'],'fuentes'=>$ref['fuentes']??[],'documento'=>$ref['documento_original']??null],
            'revision'=>['evento_id'=>(int)$review['id'],'actor_id'=>(int)$review['actor_id'],'fecha'=>$review['creado_el']],'avisos'=>$v['avisos']??[]];
    }
    public function densityReportCandidates(int $ot,int $after=0):array{
        $this->reviewReady();$this->revocationReady();$header=$this->reportOrder($ot);
        $p=$this->db->connection();
        $q=$p->prepare("SELECT r.id,r.datos,r.version,e.ensayo_codigo,pc.codigo FROM lab_resultados r JOIN lab_ejecuciones e ON e.id=r.ejecucion_id JOIN lab_puntos_control pc ON pc.id=e.punto_id WHERE pc.ot_id=? AND r.id>? AND r.estado='borrador' AND e.ensayo_codigo IN ('S14','S15') ORDER BY r.id LIMIT 101");
        $q->execute([$ot,$after]);$rows=$q->fetchAll();$more=count($rows)>100;$rows=array_slice($rows,0,100);$cursor=$after;$out=[];
        foreach($rows as $row){
            $cursor=(int)$row['id'];if(!is_string($row['datos'])||!\Demo\Core\ReportCrypto::isEncrypted($row['datos']))continue;
            $v=json_decode($this->db->reportCrypto()->decryptBytes($cursor,$row['datos'],'lab_resultado'),true,512,JSON_THROW_ON_ERROR);
            if(($v['alcance']??null)!=='piloto_no_validado')continue;
            try{$record=$this->reportDensity($cursor,$ot,$header,false);$out[]=['id'=>$cursor,'version'=>$record['version'],'codigo'=>$record['codigo'],'metodo'=>$record['metodo'],'fecha'=>$record['fecha'],'material'=>$record['contexto']['material']['nombre'],'elegible'=>true];}
            catch(InvalidArgumentException $e){$out[]=['id'=>$cursor,'version'=>(int)$row['version'],'codigo'=>$row['codigo'],'metodo'=>$row['ensayo_codigo'],'elegible'=>false,'motivo'=>$e->getMessage()];}
            catch(RuntimeException $e){if($e->getCode()!==409)throw $e;$out[]=['id'=>$cursor,'version'=>(int)$row['version'],'codigo'=>$row['codigo'],'metodo'=>$row['ensayo_codigo'],'elegible'=>false,'motivo'=>$e->getMessage()];}
        }
        return ['encabezado'=>$header,'controles'=>$out,'siguiente'=>$more?$cursor:null,'emision_oficial'=>false];
    }
    public function densityReport(int $ot,array $ids):array{
        $this->reviewReady();$this->revocationReady();
        if(!array_is_list($ids)||count($ids)<1||count($ids)>60)throw new InvalidArgumentException('Selecciona de 1 a 60 controles');
        $selected=[];foreach($ids as $value){$id=filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);if($id===false||isset($selected[$id]))throw new InvalidArgumentException('IDs inválidos o repetidos');$selected[$id]=true;}
        $p=$this->db->connection();$p->beginTransaction();
        try{
            $header=$this->reportOrder($ot,true);$records=[];$points=[];$method=null;$mode=null;
            // El orden de selección es el orden de impresión, no se reordena por fecha.
            foreach(array_keys($selected) as $id){
                $r=$this->reportDensity($id,$ot,$header,true);
                if(isset($points[$r['punto_id']]))throw new InvalidArgumentException('Punto de control repetido');
                $points[$r['punto_id']]=true;$method??=$r['metodo'];$mode??=$r['referencia']['metodo'];
                if($method!==$r['metodo']||$mode!==$r['referencia']['metodo'])throw new InvalidArgumentException('Agrupa un solo método de ensayo y tipo de referencia por informe');
                $records[]=$r;
            }
            $pages=[];foreach(array_chunk($records,6) as $rows)$pages[]=['seccion'=>'densidades','metodo'=>$method,'tipo_referencia'=>$mode,'controles'=>$rows];
            $report=self::reportPages($pages,$header,count($records));$report['plantilla']='densidades-preliminar-v1';$report['metodo']=$method;$report['tipo_referencia']=$mode;
            $p->commit();return $report;
        }catch(\Throwable $e){if($p->inTransaction())$p->rollBack();throw $e;}
    }


    private const REPORT_LAB=['S02'=>TechnicalForm::ID,'S03'=>TechnicalForm::LL,'S04'=>TechnicalForm::LP,'S01'=>TechnicalForm::GRAN,'S09'=>TechnicalForm::PN,'S10'=>TechnicalForm::PM,'S11'=>TechnicalForm::DMIN,'S12'=>TechnicalForm::DMAX,'S13'=>TechnicalForm::CBR];
    private function reportLab(int $id,int $ot,array $header,bool $lock):array{
        $p=$this->db->connection();
        $q=$p->prepare("SELECT r.id,e.id AS ejecucion_id,e.ensayo_codigo,e.fecha,m.id AS muestra_id,m.codigo AS muestra,m.fecha AS fecha_muestra,a.id AS material_id,a.nombre AS material,a.obra_id,d.identificacion,d.procedencia,d.proveedor,t.nombre AS tipo,x.ot_id AS ot_origen FROM lab_resultados r JOIN lab_ejecuciones e ON e.id=r.ejecucion_id JOIN lab_muestras m ON m.id=e.muestra_id JOIN lab_materiales a ON a.id=m.material_id LEFT JOIN lab_material_detalle d ON d.material_id=a.id LEFT JOIN lab_tipos_material t ON t.id=d.tipo_id LEFT JOIN lab_ejecucion_ot x ON x.ejecucion_id=e.id WHERE r.id=? AND a.obra_id=?".($lock?' FOR UPDATE':''));
        $q->execute([$id,$header['obra_id']]);$row=$q->fetch();
        if(!$row||!isset(self::REPORT_LAB[$row['ensayo_codigo']]))throw new InvalidArgumentException('Ensayo de laboratorio no soportado o de otra obra');
        $r=$this->reviewRecord('resultado',$id,$lock);$v=$r['contenido'];
        if($r['registro']['estado']!=='borrador'||$r['revision']!=='aprobado_piloto'||($v['requiere_repeticion']??($row['ensayo_codigo']!=='S02'))!==false||($v['definicion_id']??null)!==self::REPORT_LAB[$row['ensayo_codigo']])
            throw new RuntimeException('Ensayo #'.$id.' no tiene revisión vigente o requiere repetición',409);
        $q=$p->prepare('SELECT MAX(version) FROM lab_resultados WHERE ejecucion_id=?');$q->execute([(int)$row['ejecucion_id']]);
        if((int)$q->fetchColumn()!==(int)$r['registro']['version'])throw new RuntimeException('Ensayo tiene versión posterior',409);
        $dep=$this->dependencyStatus($r,$lock);
        if($dep['estado']!=='vigente')throw new RuntimeException('Ensayo #'.$id.': '.$dep['motivo'],409);
        $code=$row['ensayo_codigo'];$res=$v['resultados'];$keys=match($code){'S02'=>array_keys($res),'S03','S04'=>[], 'S01'=>['pasa_5','pasa_008'],'S09','S10'=>['dmcs','ho'],'S11'=>['dmin'],'S12'=>['dmax'],'S13'=>['cbr_objetivo','densidad_objetivo_kg_m3']};
        foreach($keys as $key)if(!is_numeric($res[$key]??null)||!is_finite((float)$res[$key]))throw new RuntimeException('Resultado incompleto: '.$key,409);
        $series=match($code){'S02'=>$v['mediciones']['tablas']['lecturas'],'S03','S04'=>$v['determinaciones']??[], 'S01'=>$v['curva']??[],'S09','S10'=>$v['compactacion']??[],'S11','S12'=>$v['lecturas_densidad']??[],'S13'=>$v['probetas_cbr']??[]};
        if(!$series&&!in_array($code,['S03','S04'],true))throw new RuntimeException('Serie técnica no disponible',409);
        if(in_array($code,['S03','S04'],true)){$res['estado_limite']=$v['estado_limite']??'no_informado';if($code==='S04'){$res['estado_ip']=$v['estado_ip']??'pendiente';}}
        $review=$r['historial'][0];
        return ['resultado_id'=>$id,'version'=>(int)$r['registro']['version'],'hash'=>$r['hash'],'metodo'=>$code,'fecha'=>$row['fecha'],'muestra_id'=>(int)$row['muestra_id'],'muestra'=>$row['muestra'],'fecha_muestra'=>$row['fecha_muestra'],'material'=>array_intersect_key($row,array_flip(['material_id','material','identificacion','procedencia','proveedor','tipo'])),'ot_origen'=>$row['ot_origen']===null?null:(int)$row['ot_origen'],'es_antecedente'=>$row['ot_origen']===null||(int)$row['ot_origen']!==$ot,'resultados'=>$res,'serie'=>$series,'pico_estimado'=>$v['pico_estimado']??null,'fuentes'=>$v['fuentes']??[],'referencia_consultada'=>$v['referencia_consultada']??null,'revision'=>['evento_id'=>(int)$review['id'],'actor_id'=>(int)$review['actor_id'],'fecha'=>$review['creado_el']],'avisos'=>$v['avisos']??[]];
    }
    public function labReportCandidates(int $ot,int $after=0):array{
        $this->reviewReady();$header=$this->reportOrder($ot);$p=$this->db->connection();
        $q=$p->prepare("SELECT r.id,r.version,r.datos,e.ensayo_codigo,m.codigo FROM lab_resultados r JOIN lab_ejecuciones e ON e.id=r.ejecucion_id JOIN lab_muestras m ON m.id=e.muestra_id JOIN lab_materiales a ON a.id=m.material_id WHERE a.obra_id=? AND r.id>? AND r.estado='borrador' AND e.ensayo_codigo IN ('S01','S02','S03','S04','S09','S10','S11','S12','S13') ORDER BY r.id LIMIT 101");
        $q->execute([$header['obra_id'],$after]);$rows=$q->fetchAll();$more=count($rows)>100;$rows=array_slice($rows,0,100);$out=[];$cursor=$after;
        foreach($rows as $row){
            $cursor=(int)$row['id'];if(!is_string($row['datos'])||!\Demo\Core\ReportCrypto::isEncrypted($row['datos']))continue;
            $v=json_decode($this->db->reportCrypto()->decryptBytes($cursor,$row['datos'],'lab_resultado'),true,512,JSON_THROW_ON_ERROR);if(($v['alcance']??null)!=='piloto_no_validado')continue;
            $item=['id'=>$cursor,'version'=>(int)$row['version'],'codigo'=>$row['codigo'],'metodo'=>$row['ensayo_codigo']];
            try{$r=$this->reportLab($cursor,$ot,$header,false);$out[]=$item+['elegible'=>true,'material'=>$r['material']['material'],'fecha'=>$r['fecha'],'antecedente'=>$r['es_antecedente'],'ot_origen'=>$r['ot_origen']];}
            catch(InvalidArgumentException $e){$out[]=$item+['elegible'=>false,'motivo'=>$e->getMessage()];}
            catch(RuntimeException $e){if($e->getCode()!==409)throw $e;$out[]=$item+['elegible'=>false,'motivo'=>$e->getMessage()];}
        }
        return ['encabezado'=>$header,'ensayos'=>$out,'siguiente'=>$more?$cursor:null,'emision_oficial'=>false];
    }
    private static function reportPages(array $pages,array $header,int $count):array{
        if(!$pages)throw new InvalidArgumentException('Selecciona resultados');
        $total=count($pages);foreach($pages as $i=>&$page){$page['pagina']=$i+1;$page['total_paginas']=$total;$page['encabezado']=$header;$page['fin_informe']=$i===$total-1;}unset($page);
        return ['plantilla'=>'informe-compuesto-preliminar-v1','leyenda'=>'BORRADOR DE PRUEBA — NO VÁLIDO','emision_oficial'=>false,'cantidad'=>$count,'generado_utc'=>gmdate('Y-m-d H:i:s'),'paginas'=>$pages];
    }

    public static function reportCatalog():array{
        // Transcripción del selector fotografiado 259772.jpg; mapeo a códigos internos provisional.
        return [
            'I01'=>['nombre'=>'Máxima y mínima','formato_original'=>'F-7,8-S3','requeridos'=>['S11','S12']],
            'I02'=>['nombre'=>'Granulometría y CBR','formato_original'=>'F-7,8-S1+S2','requeridos'=>['S01','S13']],
            'I03'=>['nombre'=>'Granulometría','formato_original'=>'F-7,8-S1','requeridos'=>['S01']],
            'I04'=>['nombre'=>'CBR','formato_original'=>'F-7,8-S2','requeridos'=>['S13']],
            'I05'=>['nombre'=>'Granulometría y densidad','formato_original'=>'F-7,8-S1+F-E-S1','requeridos'=>['S01','S14']],
            'I06'=>['nombre'=>'Granulometría y máxima y mínima','formato_original'=>'F-7,8-S1+S3','requeridos'=>['S01','S11','S12']],
            'I07'=>['nombre'=>'Granulometría, CBR, máxima y mínima','formato_original'=>'F-7,8-S1+S2+S3','requeridos'=>['S01','S13','S11','S12']],
            'I08'=>['nombre'=>'Granulometría, CBR y densidad','formato_original'=>'F-7,8-S1+S2+F-E-S1','requeridos'=>['S01','S13','S14']],
            'I09'=>['nombre'=>'Granulometría, CBR, densidad y estratigrafía','formato_original'=>'F-7,8-S1+S2+F-E-S1+S7','requeridos'=>['S01','S13','S14','S16']],
            'I10'=>['nombre'=>'Densidad cono','formato_original'=>'F-7,8-S4','requeridos'=>['S15']],
            'I11'=>['nombre'=>'Densidad nuclear','formato_original'=>'F-E-S1','requeridos'=>['S14']],
            'I12'=>['nombre'=>'Estratigrafía','formato_original'=>'F-E-S7 ENA','requeridos'=>['S16']],
            'I13'=>['nombre'=>'Absorción','formato_original'=>'F-E-S2 ENA','requeridos'=>['S35']],
            'I14'=>['nombre'=>'Infiltración','formato_original'=>'F-E-S3 ENA','requeridos'=>['S17']],
            'I15'=>['nombre'=>'Penetrómetro','formato_original'=>'F-E-S4 ENA','requeridos'=>['S36']],
            'I16'=>['nombre'=>'Espesor de carpetas','formato_original'=>'F-E-S5 ENA','requeridos'=>['S37']],
            'I17'=>['nombre'=>'Napa freática','formato_original'=>'F-E-S6 ENA','requeridos'=>['S16']],
            'I18'=>['nombre'=>'Condición de filtro','formato_original'=>'F-E-S8 ENA','requeridos'=>['S38']],
            'I19'=>['nombre'=>'Control cono dinámico','formato_original'=>'ENA','requeridos'=>['S18']],
        ];
    }
    private const REPORT_EXTRA=['S17','S18','S35','S36','S37','S38'];
    private function reportExtra(int $id,int $ot,array $header,bool $lock):array{
        $p=$this->db->connection();
        $q=$p->prepare("SELECT r.id,e.id AS ejecucion_id,e.ensayo_codigo,e.fecha,pc.id AS punto_id,pc.codigo,pc.material_id,m.obra_id FROM lab_resultados r JOIN lab_ejecuciones e ON e.id=r.ejecucion_id JOIN lab_puntos_control pc ON pc.id=e.punto_id JOIN lab_materiales m ON m.id=pc.material_id WHERE r.id=? AND pc.ot_id=?".($lock?' FOR UPDATE':''));
        $q->execute([$id,$ot]);$row=$q->fetch();
        if(!$row||(int)$row['obra_id']!==$header['obra_id']||!in_array($row['ensayo_codigo'],self::REPORT_EXTRA,true))throw new InvalidArgumentException('Control complementario no corresponde a OT/obra');
        $r=$this->reviewRecord('resultado',$id,$lock);$v=$r['contenido'];$code=$row['ensayo_codigo'];$suffix=in_array($code,['S17','S35'],true)?'-hidraulica-piloto-v1':'-complementario-piloto-v1';
        $q=$p->prepare('SELECT MAX(version) FROM lab_resultados WHERE ejecucion_id=?');$q->execute([(int)$row['ejecucion_id']]);
        if($r['registro']['estado']!=='borrador'||$r['revision']!=='aprobado_piloto'||(int)$q->fetchColumn()!==(int)$r['registro']['version']||($v['requiere_repeticion']??false)===true||($v['definicion_id']??null)!==$code.$suffix)throw new RuntimeException('Control complementario sin revisión vigente',409);
        $ctx=$v['contexto'];if((int)$ctx['comunes']['ot_id']!==$ot||(int)$ctx['material']['id']!==(int)$row['material_id']||(int)$ctx['material']['obra_id']!==$header['obra_id']||$ctx['punto']['codigo']!==$row['codigo']||$ctx['comunes']['fecha']!==$row['fecha'])throw new RuntimeException('Contexto de control inconsistente',409);
        $review=$r['historial'][0];
        return ['id'=>$id,'version'=>(int)$r['registro']['version'],'hash'=>$r['hash'],'metodo'=>$code,'codigo'=>$row['codigo'],'fecha'=>$row['fecha'],'material'=>$ctx['material'],'campos'=>$v['mediciones']['campos'],'tablas'=>$v['mediciones']['tablas'],'serie'=>$v['serie']??[],'resultados'=>$v['resultados'],'avisos'=>$v['avisos']??[],'referencia_consultada'=>$v['referencia_consultada']??null,'revision'=>['evento_id'=>(int)$review['id'],'actor_id'=>(int)$review['actor_id'],'fecha'=>$review['creado_el']]];
    }
    private function reportExploration(int $id,int $ot,array $header,bool $lock):array{
        $p=$this->db->connection();
        $q=$p->prepare('SELECT id,ot_id,obra_id,codigo,fecha,version,estado FROM lab_exploraciones WHERE id=? AND ot_id=?'.($lock?' FOR UPDATE':''));
        $q->execute([$id,$ot]);$row=$q->fetch();
        if(!$row||(int)$row['obra_id']!==$header['obra_id'])throw new InvalidArgumentException('Exploración ajena a OT/obra');
        $r=$this->reviewRecord('exploracion',$id,$lock);$v=$r['contenido'];$c=$v['mediciones']['campos'];
        if($row['estado']!=='borrador'||$r['revision']!=='aprobado_piloto'||($v['definicion_id']??null)!=='S16-calicata-piloto-v1'||(int)$c['ot_id']!==$ot||$c['codigo']!==$row['codigo']||$c['fecha']!==$row['fecha'])throw new RuntimeException('Exploración sin revisión vigente o contexto inconsistente',409);
        $review=$r['historial'][0];
        return ['id'=>$id,'version'=>(int)$row['version'],'hash'=>$r['hash'],'metodo'=>'S16','codigo'=>$row['codigo'],'fecha'=>$row['fecha'],'material'=>[],'campos'=>$c,'tablas'=>$v['mediciones']['tablas'],'serie'=>[],'resultados'=>[],'avisos'=>$v['avisos']??[],'referencia_consultada'=>$v['referencia_consultada']??null,'revision'=>['evento_id'=>(int)$review['id'],'actor_id'=>(int)$review['actor_id'],'fecha'=>$review['creado_el']]];
    }
    public function extraReportCandidates(int $ot,string $kind,int $after=0):array{
        $this->reviewReady();$header=$this->reportOrder($ot);$p=$this->db->connection();
        if($kind==='exploracion')$sql="SELECT id,version,datos,codigo,'S16' AS ensayo_codigo FROM lab_exploraciones WHERE ot_id=? AND id>? AND estado='borrador' ORDER BY id LIMIT 101";
        elseif($kind==='resultado')$sql="SELECT r.id,r.version,r.datos,e.ensayo_codigo,pc.codigo FROM lab_resultados r JOIN lab_ejecuciones e ON e.id=r.ejecucion_id JOIN lab_puntos_control pc ON pc.id=e.punto_id WHERE pc.ot_id=? AND r.id>? AND r.estado='borrador' AND e.ensayo_codigo IN ('S17','S18','S35','S36','S37','S38') ORDER BY r.id LIMIT 101";
        else throw new InvalidArgumentException('Clase de registro inválida');
        $q=$p->prepare($sql);$q->execute([$ot,$after]);$rows=$q->fetchAll();$more=count($rows)>100;$rows=array_slice($rows,0,100);$cursor=$after;$out=[];
        foreach($rows as $row){$cursor=(int)$row['id'];
            if(!is_string($row['datos'])||!\Demo\Core\ReportCrypto::isEncrypted($row['datos']))continue;
            $v=json_decode($this->db->reportCrypto()->decryptBytes($cursor,$row['datos'],$kind==='exploracion'?'lab_exploracion':'lab_resultado'),true,512,JSON_THROW_ON_ERROR);
            if(($v['alcance']??null)!=='piloto_no_validado')continue;
            $item=['id'=>$cursor,'version'=>(int)$row['version'],'codigo'=>$row['codigo'],'metodo'=>$row['ensayo_codigo']];
            try{$r=$kind==='exploracion'?$this->reportExploration($cursor,$ot,$header,false):$this->reportExtra($cursor,$ot,$header,false);$out[]=$item+['elegible'=>true,'fecha'=>$r['fecha']];}
            catch(InvalidArgumentException $e){$out[]=$item+['elegible'=>false,'motivo'=>$e->getMessage()];}
            catch(RuntimeException $e){if($e->getCode()!==409)throw $e;$out[]=$item+['elegible'=>false,'motivo'=>$e->getMessage()];}
        }
        return ['encabezado'=>$header,'registros'=>$out,'siguiente'=>$more?$cursor:null,'emision_oficial'=>false];
    }
    private static function reportExtraPages(array $r,string $type):array{
        $isExp=$r['metodo']==='S16';$schema=$isExp?TechnicalForm::explorationSchema():TechnicalForm::waterSchema()[$r['metodo']];
        $tables=$r['tablas'];if($isExp&&$type==='I17')$tables=array_intersect_key($tables,['napa'=>true]);
        $labels=[];foreach($schema['campos'] as $f)$labels[$f['key']]=$f['label'].(!empty($f['unit'])?' ('.$f['unit'].')':'');
        $tablesDef=[];foreach($schema['tablas'] as $t)$tablesDef[$t['key']]=$t;
        if(!$isExp&&$r['serie'])$tables['serie_derivada']=$r['serie'];
        unset($r['tablas'],$r['serie']);$r['etiquetas']=$labels;$pages=[];
        foreach($tables as $key=>$rows){
            if(!$rows)continue;
            $d=$tablesDef[$key]??null;$cols=[];if($d){foreach($d['campos'] as $f)$cols[$f['key']]=$f['label'].(!empty($f['unit'])?' ('.$f['unit'].')':'');}
            else foreach(array_keys($rows[0]) as $k)$cols[$k]=str_replace('_',' ',$k);
            // Paginación lógica conservadora; columnas largas se muestran como fichas por lectura.
            $size=$isExp?3:6;foreach(array_chunk($rows,$size) as $chunk)$pages[]=['seccion'=>'complementario','metodo'=>$r['metodo'],'registro'=>$r,'tabla'=>['nombre'=>$d['label']??'Serie derivada','columnas'=>$cols,'filas'=>$chunk]];
        }
        if(!$pages)$pages[]=['seccion'=>'complementario','metodo'=>$r['metodo'],'registro'=>$r,'tabla'=>null];
        return $pages;
    }
    private static function validateReportType(string $type,array $lab,array $field,array $extra,array $ex):?array{
        if($type==='libre')return null;
        $def=self::reportCatalog()[$type]??null;if(!$def)throw new InvalidArgumentException('Tipo de informe desconocido');
        $required=$def['requeridos'];$allowed=$required;
        if(in_array('S01',$required,true))$allowed=array_merge($allowed,['S02','S03','S04']);
        $codes=array_merge(array_column($lab,'metodo'),array_column($field,'metodo'),array_column($extra,'metodo'),array_column($ex,'metodo'));
        if(array_diff($required,$codes)||array_diff($codes,$allowed))throw new InvalidArgumentException('Faltan secciones requeridas o existen ensayos incompatibles con el tipo seleccionado');
        if(in_array('S11',$required,true)){
            $pairs=[];foreach($lab as $r)if(in_array($r['metodo'],['S11','S12'],true)){
                $sample=$r['muestra_id'];if(isset($pairs[$sample][$r['metodo']]))throw new InvalidArgumentException('Un extremo de cada tipo por muestra');
                $pairs[$sample][$r['metodo']]=$r['resultados'][$r['metodo']==='S11'?'dmin':'dmax'];
            }
            foreach($pairs as $pair)if(!isset($pair['S11'],$pair['S12'])||$pair['S11']>=$pair['S12'])throw new InvalidArgumentException('Máxima y mínima requieren pareja coherente de la misma muestra');
        }
        return $def+['id'=>$type,'mapeo'=>'provisional_no_validado'];
    }


    // Chart data are projections of reviewed stored results, never a second calculation of the test.
    private static function reportChartPoints(array $rows,string $x,string $y):array{
        $out=[];foreach($rows as $row){
            $a=$row[$x]??null;$b=$row[$y]??null;
            if((!is_int($a)&&!is_float($a))||(!is_int($b)&&!is_float($b))||!is_finite((float)$a)||!is_finite((float)$b))throw new RuntimeException('Serie gráfica incompleta; revisar registro técnico',409);
            $out[]=['x'=>$a,'y'=>$b];
        }
        if(!$out)throw new RuntimeException('Serie gráfica vacía',409);
        return $out;
    }
    private static function reportGraphPages(array $r):array{
        $series=$r['serie'];$charts=[];$code=$r['metodo'];
        $mk=static fn($title,$xl,$yl,$series,$markers=[],$log=false,$bounds=null,$note='')=>['titulo'=>$title,'eje_x'=>$xl,'eje_y'=>$yl,'series'=>$series,'marcadores'=>$markers,'log_x'=>$log,'limites_y'=>$bounds,'nota'=>$note];
        $line=static fn($label,$points)=>['nombre'=>$label,'puntos'=>$points];
        if($code==='S01'){
            $pts=self::reportChartPoints($series,'tamiz_mm','pasa_pct');
            foreach($pts as $p)if($p['x']<=0||$p['y']<0||$p['y']>100)throw new RuntimeException('Curva granulométrica fuera de escala',409);
            usort($pts,static fn($a,$b)=>$a['x']<=>$b['x']);
            $charts[]=$mk('Curva granulométrica','Abertura de tamiz (mm, escala logarítmica)','Porcentaje que pasa (%)',[$line('Valores calculados sin redondear',$pts)],[],true,[0,100],'Unión de puntos del registro; no incluye bandas de especificación ni extrapolación.');
        }elseif(in_array($code,['S09','S10'],true)){
            $pts=self::reportChartPoints($series,'humedad_pct','densidad_seca_kg_m3');
            $peak=self::reportChartPoints([$r['pico_estimado']??[]],'humedad_pct','densidad_seca_kg_m3')[0];
            $charts[]=$mk('Curva Proctor','Humedad (%)','Densidad seca (kg/m³)',[$line('Determinaciones medidas',$pts)],[$peak+['nombre'=>'Máximo estimado del registro']],false,null,'Puntos unidos mediante segmentos; el máximo estimado proviene del ajuste piloto almacenado. No se ajusta otra parábola en el informe.');
        }elseif($code==='S13'){
            $curves=[];
            foreach($series as $p){
                $pts=self::reportChartPoints($p['curva'],'penetracion_mm','tension_mpa');
                $origin=$p['origen_mm'];
                if((!is_int($origin)&&!is_float($origin))||!is_finite((float)$origin))throw new RuntimeException('Origen CBR inválido',409);
                foreach($pts as &$q)$q['x']-=$origin;unset($q);
                usort($pts,static fn($a,$b)=>$a['x']<=>$b['x']);
                $curves[]=$line('Probeta '.$p['probeta'],$pts);
            }
            // Up to four curves per page: avoid legends becoming unreadable for larger series.
            foreach(array_chunk($curves,4) as $i=>$group)$charts[]=$mk('CBR — tensión y penetración (grupo '.($i+1).')','Penetración corregida (mm)','Tensión (MPa)',$group,[],false,null,'Origen corregido con el desplazamiento registrado por probeta. Sin extrapolación ni nuevo ajuste.');
            $pts=self::reportChartPoints($series,'densidad_seca_kg_m3','cbr_seleccionado_pct');
            usort($pts,static fn($a,$b)=>$a['x']<=>$b['x']);
            $target=self::reportChartPoints([$r['resultados']],'densidad_objetivo_kg_m3','cbr_objetivo')[0];
            $charts[]=$mk('CBR — densidad seca y CBR','Densidad seca antes de inmersión (kg/m³)','CBR (%)',[$line('Probetas registradas',$pts)],[$target+['nombre'=>'CBR objetivo almacenado']],false,null,'Marcador objetivo: interpolación registrada por el motor técnico, sin recalcular ni extrapolar.');
        }
        $out=[];foreach($charts as $chart)$out[]=['seccion'=>'grafico','metodo'=>$code,'origen_grafico'=>['id'=>$r['resultado_id'],'version'=>$r['version'],'hash'=>$r['hash'],'revision'=>$r['revision'],'identificacion'=>$r['muestra'],'fecha'=>$r['fecha'],'ot_origen'=>$r['ot_origen'],'es_antecedente'=>$r['es_antecedente'],'justificacion'=>$r['justificacion_antecedente']],'grafico'=>$chart];
        return $out;
    }
    private static function reportProfilePages(array $r,string $type):array{
        if($r['metodo']!=='S16'||$type==='I17')return [];
        $layers=$r['tablas']['estratos']??[];$samples=$r['tablas']['muestras']??[];$water=$r['tablas']['napa']??[];$out=[];
        if(!$layers)throw new RuntimeException('Perfil estratigráfico sin estratos',409);
        foreach(array_chunk($layers,6) as $i=>$chunk){
            $first=$chunk[0]['desde_m'];$last=$chunk[count($chunk)-1]['hasta_m'];$prev=$first;
            foreach($chunk as $layer){
                if(abs($layer['desde_m']-$prev)>1e-8||$layer['hasta_m']<=$layer['desde_m'])throw new RuntimeException('Perfil inconsistente',409);
                $prev=$layer['hasta_m'];
            }
            $observed=array_values(array_filter($water,static fn($w)=>$w['estado']==='observada'&&$w['profundidad_m']!==null&&$w['profundidad_m']>=$first&&$w['profundidad_m']<=$last));
            $inSamples=array_values(array_filter($samples,static fn($s)=>$s['desde_m']>=$first&&$s['hasta_m']<=$last));
            $out[]=['seccion'=>'perfil','metodo'=>'S16','origen_grafico'=>['id'=>$r['id'],'version'=>$r['version'],'hash'=>$r['hash'],'revision'=>$r['revision'],'identificacion'=>$r['codigo'],'fecha'=>$r['fecha'],'ot_origen'=>null,'es_antecedente'=>false,'justificacion'=>null],
                'perfil'=>['tramo'=>$i+1,'desde_m'=>$first,'hasta_m'=>$last,'profundidad_total_m'=>$r['campos']['profundidad_m'],'estratos'=>$chunk,'muestras'=>$inSamples,'napa_observada'=>$observed]];
        }
        return $out;
    }

    public function composedReport(int $ot,array $lab,array $field,string $note='',array $extra=[],array $explorations=[],string $type='libre'):array{
        $this->reviewReady();$this->revocationReady();
        if(!array_is_list($lab)||!array_is_list($field)||count($lab)>20||count($field)>60)throw new InvalidArgumentException('Máximo 20 ensayos de laboratorio y 60 controles');
        if(!array_is_list($extra)||!array_is_list($explorations)||count($extra)>20||count($explorations)>10)throw new InvalidArgumentException('Máximo 20 controles complementarios y 10 exploraciones');
        if(!$lab&&!$field&&!$extra&&!$explorations)throw new InvalidArgumentException('Selecciona resultados');
        $note=trim($note);if(mb_strlen($note)>1000)throw new InvalidArgumentException('Justificación demasiado extensa');
        $seen=[];$normalize=static function(array $list)use(&$seen):array{$out=[];foreach($list as $v){$id=filter_var($v,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);if($id===false||isset($seen[$id]))throw new InvalidArgumentException('ID inválido o repetido');$seen[$id]=true;$out[]=$id;}return $out;};
        $lab=$normalize($lab);$field=$normalize($field);$extra=$normalize($extra);$seen=[];$explorations=$normalize($explorations);$p=$this->db->connection();$ownTransaction=!$p->inTransaction();if($ownTransaction)$p->beginTransaction();
        try{
            $header=$this->reportOrder($ot,true);$pages=[];$groups=[];$points=[];$labRecords=[];$fieldRecords=[];$extraRecords=[];$exRecords=[];
            foreach($lab as $id){$r=$this->reportLab($id,$ot,$header,true);
                if($r['es_antecedente']&&$note==='')throw new InvalidArgumentException('Justifica los antecedentes de otra OT o sin vínculo a OT');
                $r['justificacion_antecedente']=$r['es_antecedente']?$note:null;
                // Una página lógica por versión de ensayo; no fusiona muestras ni infiere un estudio común.
                $labRecords[]=$r;$pages[]=['seccion'=>'laboratorio','metodo'=>$r['metodo'],'ensayo'=>$r];array_push($pages,...self::reportGraphPages($r));
            }
            foreach($field as $id){$r=$this->reportDensity($id,$ot,$header,true);
                if(isset($points[$r['punto_id']]))throw new InvalidArgumentException('Punto repetido');
                $points[$r['punto_id']]=true;$fieldRecords[]=$r;$key=$r['metodo'].':'.$r['referencia']['metodo'];$groups[$key][]=$r;
            }
            foreach($groups as $rows)foreach(array_chunk($rows,6) as $chunk)$pages[]=['seccion'=>'densidades','metodo'=>$chunk[0]['metodo'],'tipo_referencia'=>$chunk[0]['referencia']['metodo'],'controles'=>$chunk];
            foreach($extra as $id){$r=$this->reportExtra($id,$ot,$header,true);$extraRecords[]=$r;array_push($pages,...self::reportExtraPages($r,$type));}
            foreach($explorations as $id){$r=$this->reportExploration($id,$ot,$header,true);$exRecords[]=$r;array_push($pages,...self::reportExtraPages($r,$type),...self::reportProfilePages($r,$type));}
            $catalog=self::validateReportType($type,$labRecords,$fieldRecords,$extraRecords,$exRecords);
            $report=self::reportPages($pages,$header,count($lab)+count($field)+count($extra)+count($explorations));$report['tipo_informe']=$catalog;if($ownTransaction)$p->commit();return $report;
        }catch(\Throwable $e){if($ownTransaction&&$p->inTransaction())$p->rollBack();throw $e;}
    }


    private function archiveReady():void{
        $q=$this->db->connection()->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('lab_informes_piloto','lab_informes_versiones_piloto','lab_informes_revision_piloto','obras') AND ENGINE='InnoDB'");
        if((int)$q->fetchColumn()!==4)throw new RuntimeException('Aplicar migración CL-012.6 en copia de pruebas',409);
    }
    private static function archiveJson(array $v):string{return json_encode($v,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_PRESERVE_ZERO_FRACTION);}
    private static function archiveReportHash(array $report):string{
        unset($report['generado_utc'],$report['archivo_piloto']);
        return hash('sha256',self::archiveJson($report));
    }
    private static function archiveSelection(int $ot,array $lab,array $field,string $note,array $extra,array $explorations,string $type):array{
        $normalize=static function(array $a,int $max):array{
            if(!array_is_list($a)||count($a)>$max)throw new InvalidArgumentException('Selección de informe inválida');
            $out=[];foreach($a as $value){$id=filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);if($id===false)throw new InvalidArgumentException('ID inválido');$out[]=$id;}return $out;
        };
        if($ot<1||mb_strlen($note)>1000||($type!=='libre'&&!isset(self::reportCatalog()[$type])))throw new InvalidArgumentException('Selección inválida');
        return ['ot'=>$ot,'lab'=>$normalize($lab,20),'field'=>$normalize($field,60),'note'=>trim($note),'extra'=>$normalize($extra,20),'explorations'=>$normalize($explorations,10),'type'=>$type];
    }
    private function archiveCompose(array $s):array{
        return $this->composedReport($s['ot'],$s['lab'],$s['field'],$s['note'],$s['extra'],$s['explorations'],$s['type']);
    }
    private function archiveRoot(int $id,bool $lock=false):array{
        $q=$this->db->connection()->prepare('SELECT * FROM lab_informes_piloto WHERE id=?'.($lock?' FOR UPDATE':''));
        $q->execute([$id]);$r=$q->fetch();if(!$r)throw new RuntimeException('Informe piloto inexistente',404);return $r;
    }
    private static function archiveNumber(array $root):string{
        return 'PIL-OB'.(int)$root['obra_id'].'-'.str_pad((string)$root['correlativo'],6,'0',STR_PAD_LEFT);
    }
    private function archiveMeta(array $root,array $row):array{
        return ['informe_id'=>(int)$root['id'],'version_id'=>(int)$row['id'],'numero'=>self::archiveNumber($root),'version'=>(int)$row['version'],'ot_id'=>(int)$root['ot_id'],'obra_id'=>(int)$root['obra_id'],'autor_id'=>(int)$root['autor_id'],'creado_el'=>$row['creado_el'],'pdf_hash'=>$row['pdf_hash'],'emision_oficial'=>false];
    }
    public function archiveCreate(int $actor,int $ot,array $lab,array $field,string $note,array $extra,array $explorations,string $type,string $uuid,?int $previous=null,string $reason=''):array{
        $this->archiveReady();$selection=self::archiveSelection($ot,$lab,$field,$note,$extra,$explorations,$type);
        if(!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D',$uuid))throw new InvalidArgumentException('UUID de envío inválido');
        $reason=trim($reason);if(mb_strlen($reason)>1000||($previous!==null&&mb_strlen($reason)<8)||($previous===null&&$reason!==''))throw new InvalidArgumentException('Motivo de nueva versión requerido (8–1000 caracteres)');
        $requestHash=hash('sha256',self::archiveJson(['selection'=>$selection,'previous'=>$previous,'reason'=>$reason]));
        $p=$this->db->connection();$p->beginTransaction();
        try{
            // Serialize requests by actor, and numbers by the locked work row.
            $u=$this->technicalUser($actor,true);
            if((int)$u['activo']!==1||!in_array($u['rol'],['administrador','laboratorista','digitador'],true))throw new RuntimeException('Usuario técnico activo requerido',403);
            $q=$p->prepare('SELECT id,informe_id,version,solicitud_hash,pdf_hash,creado_el FROM lab_informes_versiones_piloto WHERE actor_id=? AND client_uuid=? FOR UPDATE');$q->execute([$actor,$uuid]);$old=$q->fetch();
            if($old){if(!hash_equals($old['solicitud_hash'],$requestHash))throw new RuntimeException('UUID reutilizado para otra selección',409);$root=$this->archiveRoot((int)$old['informe_id'],true);$p->commit();return $this->archiveMeta($root,$old)+['repetido'=>true];}
            $report=$this->archiveCompose($selection);$head=$report['paginas'][0]['encabezado'];$obra=(int)$head['obra_id'];
            $q=$p->prepare('SELECT id FROM obras WHERE id=? FOR UPDATE');$q->execute([$obra]);if(!$q->fetchColumn())throw new RuntimeException('Obra no disponible',409);
            $version=1;
            if($previous===null){
                $q=$p->prepare('SELECT COALESCE(MAX(correlativo),0) FROM lab_informes_piloto WHERE obra_id=?');$q->execute([$obra]);$number=(int)$q->fetchColumn()+1;
                $q=$p->prepare('INSERT INTO lab_informes_piloto(obra_id,ot_id,correlativo,autor_id) VALUES(?,?,?,?)');$q->execute([$obra,$ot,$number,$actor]);$root=$this->archiveRoot((int)$p->lastInsertId(),true);
            }else{
                $q=$p->prepare('SELECT informe_id,version FROM lab_informes_versiones_piloto WHERE id=? FOR UPDATE');$q->execute([$previous]);$v=$q->fetch();if(!$v)throw new RuntimeException('Versión anterior inexistente',404);
                $root=$this->archiveRoot((int)$v['informe_id'],true);
                if((int)$root['autor_id']!==$actor)throw new RuntimeException('Solo el autor genera nuevas versiones',403);
                if((int)$root['ot_id']!==$ot||(int)$root['obra_id']!==$obra)throw new InvalidArgumentException('Nueva versión debe mantener OT y obra');
                $q=$p->prepare('SELECT MAX(version) FROM lab_informes_versiones_piloto WHERE informe_id=?');$q->execute([$root['id']]);$last=(int)$q->fetchColumn();
                if($last!==(int)$v['version'])throw new RuntimeException('Selecciona la última versión del informe',409);$version=$last+1;
            }
            $report['archivo_piloto']=['numero'=>self::archiveNumber($root),'version'=>$version];
            $bytes=\Demo\Core\PilotReportPdf::render($report);
            $snapshot=['selection'=>$selection,'report'=>$report,'anterior_id'=>$previous,'motivo'=>$reason,'emision_oficial'=>false];
            $json=self::archiveJson($snapshot);if(strlen($json)>8*1024*1024||strlen($bytes)>8*1024*1024)throw new InvalidArgumentException('Informe demasiado extenso para archivo piloto; reducir selección');
            $hash=hash('sha256',$json);$pdfHash=hash('sha256',$bytes);
            $q=$p->prepare('INSERT INTO lab_informes_versiones_piloto(informe_id,version,actor_id,client_uuid,solicitud_hash,datos_hash,pdf_hash) VALUES(?,?,?,?,?,?,?)');
            $q->execute([$root['id'],$version,$actor,$uuid,$requestHash,$hash,$pdfHash]);$id=(int)$p->lastInsertId();$crypto=$this->db->reportCrypto();
            $q=$p->prepare('UPDATE lab_informes_versiones_piloto SET datos=?,pdf=? WHERE id=?');$q->bindValue(1,$crypto->encryptBytes($id,$json,'lab_informe_snapshot_piloto'));$q->bindValue(2,$crypto->encryptBytes($id,$bytes,'lab_informe_pdf_piloto'),\PDO::PARAM_LOB);$q->bindValue(3,$id,\PDO::PARAM_INT);$q->execute();
            $q=$p->prepare('SELECT id,version,pdf_hash,creado_el FROM lab_informes_versiones_piloto WHERE id=?');$q->execute([$id]);$r=$q->fetch();$p->commit();return $this->archiveMeta($root,$r)+['repetido'=>false];
        }catch(\Throwable $e){if($p->inTransaction())$p->rollBack();throw $e;}
    }
    private function archiveLoad(int $id,bool $lock=false):array{
        $this->archiveReady();$p=$this->db->connection();$q=$p->prepare('SELECT * FROM lab_informes_versiones_piloto WHERE id=?'.($lock?' FOR UPDATE':''));$q->execute([$id]);$r=$q->fetch();if(!$r)throw new RuntimeException('Versión de informe piloto inexistente',404);
        $root=$this->archiveRoot((int)$r['informe_id'],$lock);$crypto=$this->db->reportCrypto();
        $json=$crypto->decryptBytes($id,$r['datos'],'lab_informe_snapshot_piloto');$pdf=$crypto->decryptBytes($id,$r['pdf'],'lab_informe_pdf_piloto');
        if(!hash_equals($r['datos_hash'],hash('sha256',$json))||!hash_equals($r['pdf_hash'],hash('sha256',$pdf))||!str_starts_with($pdf,'%PDF-'))throw new RuntimeException('Integridad de archivo no verificada',409);
        $snap=json_decode($json,true,512,JSON_THROW_ON_ERROR);
        if(($snap['emision_oficial']??null)!==false||($snap['report']['archivo_piloto']??null)!==['numero'=>self::archiveNumber($root),'version'=>(int)$r['version']]||($snap['selection']['ot']??null)!==(int)$root['ot_id'])throw new RuntimeException('Archivo piloto inconsistente',409);
        $q=$p->prepare('SELECT MAX(version) FROM lab_informes_versiones_piloto WHERE informe_id=?');$q->execute([$root['id']]);$latest=(int)$q->fetchColumn()===(int)$r['version'];
        $q=$p->prepare('SELECT * FROM lab_informes_revision_piloto WHERE version_id=?'.($lock?' FOR UPDATE':''));$q->execute([$id]);$event=$q->fetch();$review=null;
        if($event){$review=json_decode($crypto->decryptBytes((int)$event['id'],$event['datos'],'lab_informe_revision_piloto'),true,512,JSON_THROW_ON_ERROR);
            if(($review['version_id']??null)!==$id||($review['actor_id']??null)!==(int)$event['actor_id']||($review['pdf_hash']??null)!==$r['pdf_hash']||($review['datos_hash']??null)!==$r['datos_hash']||(int)$event['actor_id']===(int)$root['autor_id'])throw new RuntimeException('Constancia de revisión inconsistente',409);
            $review['fecha']=$event['creado_el'];
        }
        return ['meta'=>$this->archiveMeta($root,$r),'snapshot'=>$snap,'pdf'=>$pdf,'latest'=>$latest,'review'=>$review,'datos_hash'=>$r['datos_hash']];
    }
    private function archiveValidity(array $v):array{
        if(!$v['latest'])return ['estado'=>'historico','motivo'=>'Existe una versión posterior'];
        try{$fresh=$this->archiveCompose($v['snapshot']['selection']);}
        catch(InvalidArgumentException $e){return ['estado'=>'afectado','motivo'=>$e->getMessage()];}
        catch(RuntimeException $e){if(!in_array($e->getCode(),[403,404,409],true))throw $e;return ['estado'=>'afectado','motivo'=>$e->getMessage()];}
        if(!hash_equals(self::archiveReportHash($v['snapshot']['report']),self::archiveReportHash($fresh)))return ['estado'=>'afectado','motivo'=>'Cambió un antecedente o la composición; generar nueva versión'];
        return ['estado'=>'vigente','motivo'=>'Coincide con la composición actual de prueba'];
    }
    public function archiveDetail(int $id):array{
        $p=$this->db->connection();$p->beginTransaction();try{$v=$this->archiveLoad($id,true);$status=$this->archiveValidity($v);$p->commit();return $v['meta']+['vigencia'=>$status,'revision'=>$v['review'],'motivo_version'=>$v['snapshot']['motivo'],'anterior_id'=>$v['snapshot']['anterior_id'],'selection'=>$v['snapshot']['selection']];}catch(\Throwable $e){if($p->inTransaction())$p->rollBack();throw $e;}
    }
    public function archiveList(int $ot,int $before=0):array{
        $this->archiveReady();$p=$this->db->connection();
        $q=$p->prepare('SELECT i.id AS informe_id,i.obra_id,i.ot_id,i.correlativo,i.autor_id,v.id,v.version,v.pdf_hash,v.creado_el FROM lab_informes_piloto i JOIN lab_informes_versiones_piloto v ON v.informe_id=i.id WHERE i.ot_id=?'.($before>0?' AND v.id<?':'').' ORDER BY v.id DESC LIMIT 101');
        $q->execute($before>0?[$ot,$before]:[$ot]);$rows=$q->fetchAll();$more=count($rows)>100;$rows=array_slice($rows,0,100);$out=[];
        foreach($rows as $r){$root=$r;$root['id']=$r['informe_id'];$out[]=$this->archiveMeta($root,$r);}
        return ['versiones'=>$out,'siguiente'=>$more?(int)end($rows)['id']:null,'emision_oficial'=>false];
    }
    public function archivePdf(int $id,bool $historical=false):array{
        $p=$this->db->connection();$p->beginTransaction();
        try{$v=$this->archiveLoad($id,true);$status=$this->archiveValidity($v);
            if(!$historical&&$status['estado']!=='vigente')throw new RuntimeException('Archivo no vigente; consultar como histórico explícitamente',409);
            $p->commit();return ['pdf'=>$v['pdf'],'nombre'=>$v['meta']['numero'].'-v'.$v['meta']['version'].($historical?'-HISTORICO':'').'.pdf'];
        }catch(\Throwable $e){if($p->inTransaction())$p->rollBack();throw $e;}
    }
    public function archiveReview(int $id,int $actor,string $expected,string $note,bool $confirm):array{
        $note=trim($note);if(!$confirm||mb_strlen($note)<8||mb_strlen($note)>1000)throw new InvalidArgumentException('Confirma el cotejo e indica evidencia de 8–1000 caracteres');
        $p=$this->db->connection();$p->beginTransaction();
        try{
            $v=$this->archiveLoad($id,true);
            if($v['meta']['autor_id']===$actor||$v['review']!==null||!hash_equals($v['meta']['pdf_hash'],$expected))throw new RuntimeException('Se requiere segundo usuario, versión sin constancia y hash exacto',409);
            if($this->archiveValidity($v)['estado']!=='vigente')throw new RuntimeException('Informe no vigente',409);
            $codes=[];foreach($v['snapshot']['report']['paginas'] as $page)$codes[$page['metodo']]=true;
            $competences=[];foreach(array_keys($codes) as $code)$competences[]=$this->requireCompetence($actor,$code);
            $review=['version_id'=>$id,'actor_id'=>$actor,'pdf_hash'=>$v['meta']['pdf_hash'],'datos_hash'=>$v['datos_hash'],'nota'=>$note,'competencias'=>$competences,'cotejo_confirmado'=>true,'tipo'=>'constancia_revision_piloto','emision_oficial'=>false];
            $q=$p->prepare('INSERT INTO lab_informes_revision_piloto(version_id,actor_id) VALUES(?,?)');$q->execute([$id,$actor]);$event=(int)$p->lastInsertId();
            $q=$p->prepare('UPDATE lab_informes_revision_piloto SET datos=? WHERE id=?');$q->execute([$this->db->reportCrypto()->encryptBytes($event,self::archiveJson($review),'lab_informe_revision_piloto'),$event]);
            $p->commit();return ['id'=>$event,'version_id'=>$id,'constancia'=>true,'emision_oficial'=>false];
        }catch(\Throwable $e){if($p->inTransaction())$p->rollBack();throw $e;}
    }


    // Conciliation explicitly links a previously recorded execution; never creates a second test.
    private function operationalReady():void{
        $q=$this->db->connection()->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND ENGINE='InnoDB' AND TABLE_NAME IN ('lab_tareas','lab_ejecucion_ot','ot_servicios','servicio_ensayos','ot_ordenes','ot_obra_vinculos','lab_resultados','lab_ejecuciones')");
        if((int)$q->fetchColumn()!==8)throw new RuntimeException('Preparar esquema operativo existente en copia de pruebas',409);
        $this->reviewReady();$this->archiveReady();
    }
    public function operationalSummary(int $ot):array{
        $this->operationalReady();$head=$this->reportOrder($ot);$p=$this->db->connection();
        $plan=(new Laboratorio($this->db))->tareasOT($ot);
        $counts=['pendiente'=>0,'registrado'=>0,'en_revision'=>0,'devuelto'=>0,'revisado_piloto'=>0,'afectado'=>0,'legado_o_inconsistente'=>0];
        $tasks=[];
        foreach($plan['tareas'] as $t){
            $entry=['id'=>(int)$t['id'],'servicio'=>$t['servicio_nombre'],'grupo'=>$t['grupo'],'ordinal'=>(int)$t['ordinal'],'area'=>$t['area'],'alternativas'=>$t['alternativas'],'ejecucion_id'=>$t['ejecucion_id']===null?null:(int)$t['ejecucion_id'],'resultado_id'=>null,'estado'=>'pendiente'];
            if($entry['ejecucion_id']!==null){
                $q=$p->prepare('SELECT r.id,x.ot_id,x.servicio_id FROM lab_resultados r LEFT JOIN lab_ejecucion_ot x ON x.ejecucion_id=r.ejecucion_id WHERE r.ejecucion_id=? ORDER BY r.version DESC LIMIT 1');$q->execute([$entry['ejecucion_id']]);$row=$q->fetch();
                $entry['estado']='legado_o_inconsistente';
                if($row){$entry['resultado_id']=(int)$row['id'];
                    if((int)$row['ot_id']===$ot&&(int)$row['servicio_id']===(int)$t['servicio_id']){
                        try{$r=$this->reviewRecord('resultado',$entry['resultado_id']);
                            $entry['metodo']=$r['registro']['ensayo_codigo'];$entry['version']=(int)$r['registro']['version'];
                            if($r['registro']['estado']!=='borrador'||!in_array($entry['metodo'],explode(',',$t['alternativas']),true))$entry['estado']='legado_o_inconsistente';
                            elseif($r['revision']==='aprobado_piloto')$entry['estado']=$this->dependencyStatus($r,false)['estado']==='vigente'?'revisado_piloto':'afectado';
                            else $entry['estado']=match($r['revision']){'solicitado'=>'en_revision','devuelto'=>'devuelto',default=>'registrado'};
                        }catch(InvalidArgumentException $e){$entry['motivo']=$e->getMessage();}
                        catch(RuntimeException $e){if($e->getCode()!==409)throw $e;$entry['estado']='afectado';$entry['motivo']=$e->getMessage();}
                    }
                }
            }
            $counts[$entry['estado']]++;$tasks[]=$entry;
        }
        $q=$p->prepare('SELECT servicio_id,servicio_nombre,unidad,cantidad FROM ot_servicios WHERE ot_id=? ORDER BY servicio_id');$q->execute([$ot]);$services=$q->fetchAll();
        $q=$p->prepare('SELECT COUNT(*) FROM lab_informes_piloto WHERE ot_id=?');$q->execute([$ot]);$files=(int)$q->fetchColumn();
        return ['encabezado'=>$head,'servicios'=>$services,'tareas'=>$tasks,'conteos'=>$counts,'avisos'=>$plan['avisos'],'cambio'=>$plan['cambio'],'por_preparar'=>$plan['por_preparar'],'informes_archivados'=>$files,'emision_oficial'=>false,'entrega_cliente'=>false];
    }
    public function operationalLink(int $ot,int $taskId,int $resultId,int $actor,string $expected):array{
        $this->operationalReady();$p=$this->db->connection();$p->beginTransaction();
        try{
            $u=$this->technicalUser($actor,true);
            if((int)$u['activo']!==1||$u['rol']!=='administrador')throw new RuntimeException('Solo administrador puede conciliar tareas piloto',403);
            $header=$this->reportOrder($ot,true);
            $q=$p->prepare('SELECT * FROM lab_tareas WHERE id=? AND ot_id=? FOR UPDATE');$q->execute([$taskId,$ot]);$task=$q->fetch();if(!$task)throw new InvalidArgumentException('Tarea ajena a OT');
            $r=$this->reviewRecord('resultado',$resultId,true);$reg=$r['registro'];$code=$reg['ensayo_codigo'];$exec=(int)$reg['ejecucion_id'];
            if($reg['estado']!=='borrador'||!hash_equals($r['hash'],$expected))throw new RuntimeException('Resultado no vigente o hash cambió',409);
            $q=$p->prepare('SELECT MAX(version) FROM lab_resultados WHERE ejecucion_id=?');$q->execute([$exec]);if((int)$q->fetchColumn()!==(int)$reg['version'])throw new RuntimeException('Selecciona última versión',409);
            if(!in_array($code,explode(',',$task['alternativas']),true))throw new InvalidArgumentException('Método incompatible con tarea');
            if($reg['punto_id']!==null&&$reg['muestra_id']===null){
                $q=$p->prepare('SELECT p.ot_id,m.obra_id FROM lab_puntos_control p JOIN lab_materiales m ON m.id=p.material_id WHERE p.id=? FOR UPDATE');$q->execute([$reg['punto_id']]);$subject=$q->fetch();
                if(!$subject||(int)$subject['ot_id']!==$ot||$task['area']!=='terreno'||(int)($r['contenido']['contexto']['comunes']['ot_id']??0)!==$ot)throw new InvalidArgumentException('Control no corresponde a OT/tarea');
            }elseif($reg['muestra_id']!==null&&$reg['punto_id']===null){
                $q=$p->prepare('SELECT m.obra_id FROM lab_muestras s JOIN lab_materiales m ON m.id=s.material_id WHERE s.id=? FOR UPDATE');$q->execute([$reg['muestra_id']]);$subject=$q->fetch();
                if($task['area']!=='laboratorio')throw new InvalidArgumentException('Muestra no corresponde a tarea de terreno');
            }else throw new InvalidArgumentException('Sujeto técnico inválido');
            if(!$subject||(int)$subject['obra_id']!==$header['obra_id'])throw new InvalidArgumentException('Resultado de otra obra');
            $status=(new Laboratorio($this->db))->tareasOT($ot);
            if($status['cambio']||in_array((int)$task['servicio_id'],$status['bloqueados'],true))throw new RuntimeException('Conciliar cambios de servicios o vínculos legados primero',409);
            $q=$p->prepare('SELECT ot_id,servicio_id FROM lab_ejecucion_ot WHERE ejecucion_id=? FOR UPDATE');$q->execute([$exec]);$existing=$q->fetch();
            if($task['ejecucion_id']!==null){
                if((int)$task['ejecucion_id']===$exec&&$existing&&(int)$existing['ot_id']===$ot&&(int)$existing['servicio_id']===(int)$task['servicio_id']){$p->commit();return ['tarea_id'=>$taskId,'ejecucion_id'=>$exec,'repetido'=>true];}
                throw new RuntimeException('Tarea ya vinculada',409);
            }
            if($existing)throw new RuntimeException('Ejecución ya vinculada a un servicio',409);
            $q=$p->prepare('SELECT id FROM lab_tareas WHERE ejecucion_id=? FOR UPDATE');$q->execute([$exec]);if($q->fetchColumn())throw new RuntimeException('Ejecución ya utilizada',409);
            $q=$p->prepare('INSERT INTO lab_ejecucion_ot(ejecucion_id,ot_id,servicio_id,servicio_nombre) VALUES(?,?,?,?)');$q->execute([$exec,$ot,$task['servicio_id'],$task['servicio_nombre']]);
            $q=$p->prepare('UPDATE lab_tareas SET ejecucion_id=? WHERE id=? AND ejecucion_id IS NULL');$q->execute([$exec,$taskId]);if($q->rowCount()!==1)throw new RuntimeException('Conflicto de tarea',409);
            $p->commit();return ['tarea_id'=>$taskId,'ejecucion_id'=>$exec,'repetido'=>false];
        }catch(\Throwable $e){if($p->inTransaction())$p->rollBack();throw $e;}
    }

    public function save(int $sample,string $date,string $uuid,int $actor,string $definition,array $input): array {
        $payload=TechnicalForm::calculate($definition,$input);
        if($definition===TechnicalForm::CBR){
            $m=$payload['mediciones']['campos'];$id=$m['proctor_id'];
            if($id===null)throw new InvalidArgumentException('Guardar CBR requiere Proctor guardado de la misma muestra');
            $source=$this->cbrProctor($sample,(int)$id);
            if($m['energia']!==$source['energia']||$m['metodo']!==$source['metodo']||abs($m['dmcs']-(float)$source['dmcs'])>1e-8||abs($m['ho']-(float)$source['ho'])>1e-8)throw new InvalidArgumentException('Antecedente no coincide con Proctor guardado; recarga referencia');
            $payload['fuentes']=['proctor'=>$source];
        }
        $pdo=$this->db->connection();
        // Evitar escrituras parciales en instalaciones con motor no transaccional o migración ausente.
        $count=(int)$pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('lab_muestras','lab_ejecuciones','lab_resultados','lab_form_envios') AND ENGINE='InnoDB'")->fetchColumn();
        if($count!==4)throw new RuntimeException('Esquema piloto no preparado',409);
        $json=json_encode($payload,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
        $hash=hash('sha256',json_encode([$sample,$date,$payload],JSON_THROW_ON_ERROR));
        $pdo->beginTransaction();
        try {
            $q=$pdo->prepare('INSERT INTO lab_form_envios(actor_id,client_uuid,request_hash) VALUES(?,?,?) ON DUPLICATE KEY UPDATE client_uuid=client_uuid');
            $q->execute([$actor,$uuid,$hash]);
            $q=$pdo->prepare('SELECT request_hash,resultado_id FROM lab_form_envios WHERE actor_id=? AND client_uuid=? FOR UPDATE');
            $q->execute([$actor,$uuid]);$sent=$q->fetch();
            if(!hash_equals($sent['request_hash'],$hash))throw new RuntimeException('Identificador ya utilizado con otros datos',409);
            if($sent['resultado_id']!==null){$pdo->commit();return ['id'=>(int)$sent['resultado_id'],'repetido'=>true];}
            $q=$pdo->prepare('SELECT id FROM lab_muestras WHERE id=? FOR UPDATE');$q->execute([$sample]);
            if(!$q->fetchColumn())throw new InvalidArgumentException('Muestra de prueba inexistente');
            $q=$pdo->prepare('INSERT INTO lab_ejecuciones(muestra_id,punto_id,ensayo_codigo,fecha,creado_por) VALUES(?,NULL,?,?,?)');
            $q->execute([$sample,TechnicalForm::definition($definition)['ensayo_codigo'],$date,$actor]);$execution=(int)$pdo->lastInsertId();
            $q=$pdo->prepare('INSERT INTO lab_resultados(ejecucion_id,version,creado_por) VALUES(?,1,?)');
            $q->execute([$execution,$actor]);$id=(int)$pdo->lastInsertId();
            $enc=$this->db->reportCrypto()->encryptBytes($id,$json,'lab_resultado');
            $q=$pdo->prepare('UPDATE lab_resultados SET datos=? WHERE id=?');$q->execute([$enc,$id]);
            $q=$pdo->prepare('UPDATE lab_form_envios SET resultado_id=? WHERE actor_id=? AND client_uuid=?');$q->execute([$id,$actor,$uuid]);
            $pdo->commit();return ['id'=>$id,'repetido'=>false];
        } catch(\Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }
}
