<?php
declare(strict_types=1);
namespace Demo\Controllers;

use Demo\Core\Database;
use Demo\Core\Http;
use Demo\Core\TechnicalForm;
use Demo\Middleware\Security;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Message\ResponseInterface as Response;
use InvalidArgumentException;
use RuntimeException;

final class TechnicalFormController {
    public function __construct(private Database $db,private array $config) {}
    public function catalog(Request $r,Response $s): Response {
        Security::requireRole('administrador');
        return Http::json($s,['definiciones'=>TechnicalForm::catalog(),
            'guardado_habilitado'=>($this->config['technical_forms_test_write']??false)===true]);
    }
    private function payload(array $a): array {
        if(!is_string($a['definicion_id']??null)||!is_array($a['entrada']??null))
            throw new InvalidArgumentException('Definición y entrada requeridas');
        return TechnicalForm::calculate($a['definicion_id'],$a['entrada']);
    }
    public function preview(Request $r,Response $s): Response {
        Security::requireRole('administrador');Security::csrf($r);
        return Http::json($s,$this->payload(Http::jsonBody($r)));
    }
    public function save(Request $r,Response $s): Response {
        $u=Security::requireRole('administrador');Security::csrf($r);
        if(($this->config['technical_forms_test_write']??false)!==true)
            throw new RuntimeException('Guardado piloto deshabilitado; requiere entorno de pruebas',403);
        $a=Http::jsonBody($r);$payload=$this->payload($a);
        $sample=filter_var($a['muestra_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        $uuid=$a['client_uuid']??null;$date=$a['fecha']??null;
        $parsed=is_string($date)?\DateTimeImmutable::createFromFormat('!Y-m-d',$date):false;
        if($sample===false||!is_string($uuid)||!preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$uuid)
            ||!$parsed||$parsed->format('Y-m-d')!==$date) throw new InvalidArgumentException('Muestra, fecha o identificador inválidos');
        $pdo=$this->db->connection();$actor=(int)$u['id'];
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
            if($sent['resultado_id']!==null){$pdo->commit();return Http::json($s,['id'=>(int)$sent['resultado_id'],'repetido'=>true]);}
            $q=$pdo->prepare('SELECT id FROM lab_muestras WHERE id=? FOR UPDATE');$q->execute([$sample]);
            if(!$q->fetchColumn())throw new InvalidArgumentException('Muestra de prueba inexistente');
            $q=$pdo->prepare('INSERT INTO lab_ejecuciones(muestra_id,punto_id,ensayo_codigo,fecha,creado_por) VALUES(?,NULL,?,?,?)');
            $q->execute([$sample,'S02',$date,$actor]);$execution=(int)$pdo->lastInsertId();
            $q=$pdo->prepare('INSERT INTO lab_resultados(ejecucion_id,version,creado_por) VALUES(?,1,?)');
            $q->execute([$execution,$actor]);$id=(int)$pdo->lastInsertId();
            $enc=$this->db->reportCrypto()->encryptBytes($id,$json,'lab_resultado');
            $q=$pdo->prepare('UPDATE lab_resultados SET datos=? WHERE id=?');$q->execute([$enc,$id]);
            $q=$pdo->prepare('UPDATE lab_form_envios SET resultado_id=? WHERE actor_id=? AND client_uuid=?');$q->execute([$id,$actor,$uuid]);
            $pdo->commit();return Http::json($s,['id'=>$id,'repetido'=>false],201);
        } catch(\Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }
}
