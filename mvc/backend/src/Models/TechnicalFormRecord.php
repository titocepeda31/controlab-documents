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
        return $this->persistFieldRecords($method,$records,$rows,$actor,$write);
    }
    public function waterSave(string $method,array $input,int $actor,string $uuid):array{
        return $this->persistFieldRecords($method,[TechnicalForm::waterResult($method,$input)],[['client_uuid'=>$uuid]],$actor,true);
    }
    private function persistFieldRecords(string $method,array $records,array $rows,int $actor,bool $write):array{
        $c=$records[0]['contexto']['comunes'];
        $pdo=$this->db->connection();
        $needsRef=$c['referencia']!=='sin_referencia';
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
            $q=$pdo->prepare("SELECT m.id,m.nombre,m.obra_id,d.identificacion,d.procedencia,d.proveedor,t.nombre AS tipo FROM lab_materiales m LEFT JOIN lab_material_detalle d ON d.material_id=m.id LEFT JOIN lab_tipos_material t ON t.id=d.tipo_id JOIN ot_obra_vinculos v ON v.obra_id=m.obra_id JOIN ot_ordenes o ON o.id=v.ot_id WHERE m.id=? AND o.id=? AND o.estado<>'cancelada'".($write?' FOR UPDATE':''));
            $q->execute([(int)$c['material_id'],(int)$c['ot_id']]);$mat=$q->fetch();if(!$mat)throw new InvalidArgumentException('Material y OT no corresponden a la misma obra activa');
            $sources=[];
            foreach($records as $i=>&$r){
                $p=$r['contexto']['punto'];$r['contexto']['material']=['id'=>(int)$mat['id'],'nombre'=>$mat['nombre'],'obra_id'=>(int)$mat['obra_id'],'identificacion'=>$mat['identificacion'],'tipo'=>$mat['tipo'],'procedencia'=>$mat['procedencia'],'proveedor'=>$mat['proveedor']];
                $dry=$r['resultados']['dcs_kg_m3']??null;$material=(int)$mat['id'];
                if($c['referencia']==='proctor'){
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
