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
    private function technicalAccess():array{
        $u=Security::requireRole('administrador','laboratorista','digitador');
        if($u['rol']!=='administrador'&&($this->config['technical_forms_test_write']??false)!==true)throw new RuntimeException('Acceso técnico no habilitado fuera de pruebas',403);
        return $u;
    }
    public function catalog(Request $r,Response $s): Response {
        $u=$this->technicalAccess();
        return Http::json($s,['definiciones'=>TechnicalForm::catalog(),'usuario_id'=>(int)$u['id'],'rol'=>$u['rol'],'codigos_competencia'=>\Demo\Models\TechnicalFormRecord::competenceCodes(),'tipos_informe'=>\Demo\Models\TechnicalFormRecord::reportCatalog(),
            'referencia_externa'=>TechnicalForm::externalReferenceSchema(),'terreno'=>TechnicalForm::fieldSchema(),'exploracion'=>TechnicalForm::explorationSchema(),'hidraulica'=>TechnicalForm::waterSchema(),'guardado_habilitado'=>($this->config['technical_forms_test_write']??false)===true]);
    }
    private function payload(array $a): array {
        if(!is_string($a['definicion_id']??null)||!is_array($a['entrada']??null))
            throw new InvalidArgumentException('Definición y entrada requeridas');
        return TechnicalForm::calculate($a['definicion_id'],$a['entrada']);
    }
    public function preview(Request $r,Response $s): Response {
        $this->technicalAccess();Security::csrf($r);
        return Http::json($s,$this->payload(Http::jsonBody($r)));
    }
    public function classification(Request $r,Response $s): Response {
        $this->technicalAccess();Security::csrf($r);
        if(($this->config['technical_forms_test_write']??false)!==true)throw new RuntimeException('Clasificación habilitada solo en entorno de pruebas',403);
        $a=Http::jsonBody($r);$sample=filter_var($a['muestra_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if($sample===false)throw new InvalidArgumentException('Muestra inválida');
        $model=new \Demo\Models\TechnicalFormRecord($this->db);
        if(!isset($a['resultados']))return Http::json($s,['candidatos'=>$model->classificationCandidates($sample)]);
        if(!is_array($a['resultados'])||($a['mineral_confirmado']??false)!==true)throw new InvalidArgumentException('Confirma suelo mineral no orgánico para el piloto');
        return Http::json($s,$model->classifySample($sample,$a['resultados']));
    }
    public function relativeDensity(Request $r,Response $s): Response {
        $this->technicalAccess();Security::csrf($r);
        if(($this->config['technical_forms_test_write']??false)!==true)throw new RuntimeException('Solo entorno de pruebas',403);
        $a=Http::jsonBody($r);$sample=filter_var($a['muestra_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if($sample===false)throw new InvalidArgumentException('Muestra inválida');
        $model=new \Demo\Models\TechnicalFormRecord($this->db);
        if(!isset($a['resultados']))return Http::json($s,['candidatos'=>$model->densityCandidates($sample)]);
        $field=$a['densidad_terreno_kg_m3']??null;$origin=$a['origen']??null;
        if(!is_array($a['resultados'])||!is_numeric($field)||!is_string($origin))throw new InvalidArgumentException('Completa referencias y densidad seca de terreno en kg/m³');
        return Http::json($s,$model->relativeSample($sample,$a['resultados'],(float)$field,$origin));
    }
    public function cbrProctor(Request $r,Response $s):Response{
        $this->technicalAccess();Security::csrf($r);
        if(($this->config['technical_forms_test_write']??false)!==true)throw new RuntimeException('Solo entorno de pruebas',403);
        $a=Http::jsonBody($r);$sample=filter_var($a['muestra_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        $id=filter_var($a['resultado_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if($sample===false||$id===false)throw new InvalidArgumentException('Completa muestra y resultado Proctor');
        return Http::json($s,(new \Demo\Models\TechnicalFormRecord($this->db))->cbrProctor($sample,$id));
    }
    public function fieldBatch(Request $r,Response $s):Response{
        $u=$this->technicalAccess();Security::csrf($r);$a=Http::jsonBody($r);
        $enabled=($this->config['technical_forms_test_write']??false)===true;
        $model=new \Demo\Models\TechnicalFormRecord($this->db);
        if(($a['accion']??null)==='referencias'){
            if(!$enabled)throw new RuntimeException('Solo entorno de pruebas',403);
            $ot=filter_var($a['ot_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            $mat=filter_var($a['material_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            if($ot===false||$mat===false||!is_string($a['metodo_referencia']??null))throw new InvalidArgumentException('Completa OT, material y método');
            $origin=$a['origen']??'propio';if(!is_string($origin))throw new InvalidArgumentException('Origen inválido');
            return Http::json($s,$model->fieldReferenceCandidates($ot,$mat,$a['metodo_referencia'],$origin));
        }
        if(($a['accion']??null)==='listar'){
            if(!$enabled)throw new RuntimeException('Solo entorno de pruebas',403);
            $ot=filter_var($a['ot_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            if($ot===false)throw new InvalidArgumentException('OT inválida');
            return Http::json($s,['controles'=>$model->fieldResults($ot),'guardado'=>false]);
        }
        if(!in_array($a['accion']??null,['calcular','guardar'],true)||!is_string($a['metodo']??null)||!is_array($a['comunes']??null)||!is_array($a['controles']??null))throw new InvalidArgumentException('Solicitud de terreno inválida');
        $write=$a['accion']==='guardar';
        if(!$enabled&&($write||($a['comunes']['referencia']??null)!=='sin_referencia'))throw new RuntimeException('Guardado y referencias de terreno solo en copia de pruebas',403);
        return Http::json($s,$model->fieldBatch($a['metodo'],$a['comunes'],$a['controles'],(int)$u['id'],$write));
    }
    public function exploration(Request $r,Response $s):Response {
        $u=$this->technicalAccess();Security::csrf($r);$a=Http::jsonBody($r);
        $action=$a['accion']??null;
        if($action==='previsualizar'){
            if(!is_array($a['entrada']??null))throw new InvalidArgumentException('Entrada inválida');
            return Http::json($s,TechnicalForm::exploration($a['entrada']));
        }
        if(($this->config['technical_forms_test_write']??false)!==true)throw new RuntimeException('Solo entorno de pruebas',403);
        $model=new \Demo\Models\TechnicalFormRecord($this->db);
        if($action==='listar'){
            $ot=filter_var($a['ot_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            if($ot===false)throw new InvalidArgumentException('OT inválida');
            return Http::json($s,['exploraciones'=>$model->explorationResults($ot)]);
        }
        if($action!=='guardar'||!is_array($a['entrada']??null)||!is_string($a['client_uuid']??null))throw new InvalidArgumentException('Solicitud inválida');
        $v=$model->saveExploration($a['entrada'],(int)$u['id'],$a['client_uuid']);
        return Http::json($s,$v,$v['repetido']?200:201);
    }
    public function water(Request $r,Response $s):Response{
        $u=$this->technicalAccess();Security::csrf($r);$a=Http::jsonBody($r);
        $action=$a['accion']??null;
        if($action==='calcular'){
            if(!is_string($a['metodo']??null)||!is_array($a['entrada']??null))throw new InvalidArgumentException('Entrada requerida');
            return Http::json($s,TechnicalForm::waterResult($a['metodo'],$a['entrada']));
        }
        if(($this->config['technical_forms_test_write']??false)!==true)throw new RuntimeException('Solo entorno de pruebas',403);
        $model=new \Demo\Models\TechnicalFormRecord($this->db);
        if($action==='listar'){
            $ot=filter_var($a['ot_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            if($ot===false)throw new InvalidArgumentException('OT inválida');return Http::json($s,['controles'=>$model->waterResults($ot)]);
        }
        if($action!=='guardar'||!is_string($a['metodo']??null)||!is_array($a['entrada']??null)||!is_string($a['client_uuid']??null))throw new InvalidArgumentException('Solicitud inválida');
        return Http::json($s,$model->waterSave($a['metodo'],$a['entrada'],(int)$u['id'],$a['client_uuid']));
    }

    public function review(Request $r,Response $s):Response{
        $u=$this->technicalAccess();Security::csrf($r);
        if(($this->config['technical_forms_test_write']??false)!==true)throw new RuntimeException('Solo entorno de pruebas',403);
        $a=Http::jsonBody($r);$m=new \Demo\Models\TechnicalFormRecord($this->db);$actor=(int)$u['id'];
        $id=filter_var($a['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        $action=$a['accion']??null;$kind=$a['tipo']??null;
        if(in_array($action,['mis_competencias','competencias','competencia_historial','competencia_cambiar'],true)){
            if($action==='mis_competencias')return Http::json($s,$m->competenceStatus($actor));
            Security::requireRole('administrador');
            $target=filter_var($a['usuario_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            if($target===false)throw new InvalidArgumentException('Usuario inválido');
            if($action==='competencias')return Http::json($s,$m->competenceStatus($target));
            if(!is_string($a['codigo']??null))throw new InvalidArgumentException('Código inválido');
            if($action==='competencia_historial')return Http::json($s,$m->competenceHistory($target,$a['codigo']));
            if(!is_string($a['decision']??null)||!is_string($a['nota']??null)||(isset($a['vigente_hasta'])&&!is_string($a['vigente_hasta'])))throw new InvalidArgumentException('Decisión y evidencia requeridas');
            return Http::json($s,$m->changeCompetence($actor,$target,$a['codigo'],$a['decision'],$a['vigente_hasta']??null,$a['nota']),201);
        }
        if(in_array($action,['dependencias','revocar_referencia','corregir_referencia'],true)){
            if($id===false)throw new InvalidArgumentException('ID inválido');
            if($action==='dependencias'){
                $after=filter_var($a['despues']??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
                if($after===false||!is_string($a['origen']??null))throw new InvalidArgumentException('Origen/cursor inválido');
                return Http::json($s,$m->affectedResults($a['origen'],$id,$after));
            }
            if(!is_string($a['nota']??null))throw new InvalidArgumentException('Motivo requerido');
            if($action==='revocar_referencia'){
                if(!is_string($a['origen']??null))throw new InvalidArgumentException('Origen inválido');
                return Http::json($s,$m->revokePilotReference($a['origen'],$id,$actor,$a['nota']),201);
            }
            $ref=filter_var($a['referencia_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            if($ref===false||!is_string($a['hash']??null)||!is_string($a['modo']??null)||!is_string($a['aplicabilidad']??null))throw new InvalidArgumentException('Nueva referencia y justificación requeridas');
            return Http::json($s,$m->correctFieldReference($id,$actor,$a['hash'],$a['nota'],$a['modo'],$ref,$a['aplicabilidad']),201);
        }
        if(in_array($action,['informe_densidades_candidatos','informe_densidades_previo'],true)){
            $ot=filter_var($a['ot_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            if($ot===false)throw new InvalidArgumentException('OT inválida');
            if($action==='informe_densidades_candidatos'){
                $after=filter_var($a['despues']??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
                if($after===false)throw new InvalidArgumentException('Cursor inválido');
                return Http::json($s,$m->densityReportCandidates($ot,$after));
            }
            if(!is_array($a['resultados']??null))throw new InvalidArgumentException('Selecciona resultados');
            return Http::json($s,$m->densityReport($ot,$a['resultados']));
        }
        if(in_array($action,['informe_laboratorio_candidatos','informe_compuesto_previo','informe_extra_candidatos','informe_compuesto_pdf'],true)){
            $ot=filter_var($a['ot_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            if($ot===false)throw new InvalidArgumentException('OT inválida');
            if($action==='informe_extra_candidatos'){
                $after=filter_var($a['despues']??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
                if($after===false||!is_string($a['clase']??null))throw new InvalidArgumentException('Clase o cursor inválido');
                return Http::json($s,$m->extraReportCandidates($ot,$a['clase'],$after));
            }
            if($action==='informe_laboratorio_candidatos'){
                $after=filter_var($a['despues']??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
                if($after===false)throw new InvalidArgumentException('Cursor inválido');
                return Http::json($s,$m->labReportCandidates($ot,$after));
            }
            if(!is_array($a['laboratorio']??null)||!is_array($a['terreno']??null)||!is_string($a['justificacion']??''))throw new InvalidArgumentException('Selección inválida');
            $extra=$a['complementarios']??[];$explorations=$a['exploraciones']??[];$type=$a['tipo_informe']??'libre';
            if(!is_array($extra)||!is_array($explorations)||!is_string($type))throw new InvalidArgumentException('Selección de tipo o registros inválida');
            $report=$m->composedReport($ot,$a['laboratorio'],$a['terreno'],$a['justificacion']??'',$extra,$explorations,$type);
            if($action==='informe_compuesto_pdf'){
                $pdf=\Demo\Core\PilotReportPdf::render($report);
                $s->getBody()->write($pdf);
                return $s->withHeader('Content-Type','application/pdf')->withHeader('Content-Disposition','attachment; filename="controlab-piloto-ot-'.$ot.'.pdf"')->withHeader('Cache-Control','no-store, private')->withHeader('X-Content-Type-Options','nosniff');
            }
            return Http::json($s,$report);
        }
        if(in_array($action,['archivo_crear','archivo_listar','archivo_ver','archivo_pdf','archivo_revisar'],true)){
            if($action==='archivo_crear'||$action==='archivo_listar'){
                $ot=filter_var($a['ot_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
                if($ot===false)throw new InvalidArgumentException('OT inválida');
                if($action==='archivo_listar'){
                    $before=filter_var($a['antes']??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
                    if($before===false)throw new InvalidArgumentException('Cursor inválido');
                    return Http::json($s,$m->archiveList($ot,$before));
                }
                $previous=isset($a['anterior_id'])?filter_var($a['anterior_id'],FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]):null;
                if($previous===false||!is_array($a['laboratorio']??null)||!is_array($a['terreno']??null)||!is_array($a['complementarios']??null)||!is_array($a['exploraciones']??null)||!is_string($a['tipo_informe']??null)||!is_string($a['justificacion']??'')||!is_string($a['uuid']??null)||!is_string($a['motivo']??''))throw new InvalidArgumentException('Solicitud de archivo inválida');
                return Http::json($s,$m->archiveCreate($actor,$ot,$a['laboratorio'],$a['terreno'],$a['justificacion']??'',$a['complementarios'],$a['exploraciones'],$a['tipo_informe'],$a['uuid'],$previous,$a['motivo']??''),201);
            }
            if($id===false)throw new InvalidArgumentException('ID de versión inválido');
            if($action==='archivo_ver')return Http::json($s,$m->archiveDetail($id));
            if($action==='archivo_revisar'){
                if(!is_string($a['pdf_hash']??null)||!is_string($a['nota']??null))throw new InvalidArgumentException('Constancia incompleta');
                return Http::json($s,$m->archiveReview($id,$actor,$a['pdf_hash'],$a['nota'],($a['confirmado']??false)===true),201);
            }
            $file=$m->archivePdf($id,($a['historico']??false)===true);
            $s->getBody()->write($file['pdf']);
            return $s->withHeader('Content-Type','application/pdf')->withHeader('Content-Disposition','attachment; filename="'.$file['nombre'].'"')->withHeader('Cache-Control','no-store, private')->withHeader('X-Content-Type-Options','nosniff');
        }
        if(in_array($action,['operacion_resumen','operacion_vincular','operacion_preparar'],true)){
            $ot=filter_var($a['ot_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            if($ot===false)throw new InvalidArgumentException('OT inválida');
            if($action==='operacion_resumen')return Http::json($s,$m->operationalSummary($ot));
            Security::requireRole('administrador');
            if($action==='operacion_preparar'){
                (new \Demo\Models\Laboratorio($this->db))->prepararTareas($ot,$actor);
                return Http::json($s,$m->operationalSummary($ot));
            }
            $task=filter_var($a['tarea_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            if($task===false||$id===false||!is_string($a['hash']??null))throw new InvalidArgumentException('Tarea, resultado y hash requeridos');
            return Http::json($s,$m->operationalLink($ot,$task,$id,$actor,$a['hash']));
        }
        if($action==='crear_externa'){
            if(!is_array($a['entrada']??null))throw new InvalidArgumentException('Datos externos requeridos');
            return Http::json($s,$m->createExternalReference($actor,$a['entrada']),201);
        }
        if($action==='ver_externa'||$action==='revisar_externa'){
            if($id===false)throw new InvalidArgumentException('ID externo inválido');
            if($action==='ver_externa')return Http::json($s,$m->externalReferenceDetail($id));
            if(!is_string($a['hash']??null)||!is_string($a['decision']??null)||!is_string($a['nota']??null))throw new InvalidArgumentException('Revisión externa incompleta');
            return Http::json($s,$m->reviewExternalReference($id,$actor,$a['hash'],$a['decision'],$a['nota'],($a['confirmado']??false)===true));
        }
        if($action==='crear_referencia'){
            $first=filter_var($a['resultado_1']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            $second=isset($a['resultado_2'])?filter_var($a['resultado_2'],FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]):null;
            if($first===false||$second===false||!is_string($a['metodo']??null)||!is_string($a['nota']??null))throw new InvalidArgumentException('Selecciona fuentes y motivo');
            return Http::json($s,$m->createPilotReference($actor,$a['metodo'],$first,$second,$a['nota']),201);
        }
        if($id===false)throw new InvalidArgumentException('ID inválido');
        if($action==='ver_referencia')return Http::json($s,$m->pilotReference($id));
        if(!is_string($kind))throw new InvalidArgumentException('Tipo inválido');
        if($action==='ver')return Http::json($s,$m->reviewDetail($kind,$id));
        if(!is_string($action)||!is_string($a['hash']??null)||!is_string($a['nota']??null))throw new InvalidArgumentException('Acción, hash y nota requeridos');
        if($action==='corregir'){
            if($kind!=='resultado'||!is_array($a['entrada']??null))throw new InvalidArgumentException('Entrada de corrección inválida');
            return Http::json($s,$m->correctSample($id,$actor,$a['hash'],$a['nota'],$a['entrada']),201);
        }
        return Http::json($s,$m->reviewAction($kind,$id,$actor,$action,$a['hash'],$a['nota'],($a['confirmado']??false)===true));
    }
    public function save(Request $r,Response $s): Response {
        $u=$this->technicalAccess();Security::csrf($r);
        if(($this->config['technical_forms_test_write']??false)!==true)
            throw new RuntimeException('Guardado piloto deshabilitado; requiere entorno de pruebas',403);
        $a=Http::jsonBody($r);
        if(!is_string($a['definicion_id']??null)||!is_array($a['entrada']??null))throw new InvalidArgumentException('Definición y entrada requeridas');
        $sample=filter_var($a['muestra_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        $uuid=$a['client_uuid']??null;$date=$a['fecha']??null;
        $parsed=is_string($date)?\DateTimeImmutable::createFromFormat('!Y-m-d',$date):false;
        if($sample===false||!is_string($uuid)||!preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$uuid)
            ||!$parsed||$parsed->format('Y-m-d')!==$date) throw new InvalidArgumentException('Muestra, fecha o identificador inválidos');
        $record=(new \Demo\Models\TechnicalFormRecord($this->db))->save($sample,$date,$uuid,(int)$u['id'],$a['definicion_id'],$a['entrada']);
        return Http::json($s,$record,$record['repetido']?200:201);
    }
}
