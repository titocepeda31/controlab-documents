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
