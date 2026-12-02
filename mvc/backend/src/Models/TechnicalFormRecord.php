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
    public function save(int $sample,string $date,string $uuid,int $actor,string $definition,array $input): array {
        $payload=TechnicalForm::calculate($definition,$input);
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
