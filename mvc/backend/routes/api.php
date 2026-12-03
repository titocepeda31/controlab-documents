<?php
declare(strict_types=1);

use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Message\ResponseInterface as Response;

$app->get('/',static function(Request $request,Response $response) use ($config) {
    return $response->withHeader('Location',rtrim($config['base_path'],'/').'/dashboard.html')->withStatus(302);
});
$app->get('/api/session',[$auth,'session']);
// Version POST no cacheable del mismo endpoint (sin cambios de estado).
$app->post('/api/session',[$auth,'session']);
$app->post('/api/login',[$auth,'login']);
$app->post('/api/logout',[$auth,'logout']);
$app->get('/api/catalogo/empresas',[$catalogoOperativoController,'empresas']);
$app->post('/api/catalogo/empresas',[$catalogoOperativoController,'crearEmpresa']);
$app->put('/api/catalogo/empresas/{id:[0-9]+}',[$catalogoOperativoController,'editarEmpresa']);
$app->get('/api/catalogo/obras',[$catalogoOperativoController,'obras']);
$app->get('/api/catalogo/buscar-direccion',[$catalogoOperativoController,'buscarDireccion']);
$app->put('/api/catalogo/obras/{id:[0-9]+}/ubicacion',[$catalogoOperativoController,'guardarUbicacion']);
$app->post('/api/catalogo/obras',[$catalogoOperativoController,'crearObra']);
$app->put('/api/catalogo/obras/{id:[0-9]+}',[$catalogoOperativoController,'editarObra']);
$app->get('/api/catalogo/personal',[$catalogoOperativoController,'personal']);
$app->post('/api/catalogo/personal',[$catalogoOperativoController,'crearPersonal']);
$app->put('/api/catalogo/personal/{id:[0-9]+}',[$catalogoOperativoController,'editarPersonal']);
$app->get('/api/catalogo/servicios',[$catalogoOperativoController,'servicios']);
$app->post('/api/catalogo/servicios',[$catalogoOperativoController,'crearServicio']);
$app->put('/api/catalogo/servicios/{id:[0-9]+}',[$catalogoOperativoController,'editarServicio']);
$app->get('/api/ot',[$ordenTrabajoController,'index']);
$app->get('/api/ot/vehiculos',[$ordenTrabajoController,'vehiculos']);
$app->post('/api/ot/vehiculos',[$ordenTrabajoController,'crearVehiculo']);
$app->get('/api/ot/equipo',[$ordenTrabajoController,'equipo']);
$app->get('/api/ot/{id:[0-9]+}',[$ordenTrabajoController,'show']);
$app->post('/api/ot',[$ordenTrabajoController,'create']);
$app->put('/api/ot/{id:[0-9]+}',[$ordenTrabajoController,'update']);
$app->get('/api/usuarios',[$usuariosController,'index']);
$app->post('/api/usuarios',[$usuariosController,'create']);
$app->patch('/api/usuarios/{id:[0-9]+}',[$usuariosController,'update']);
$app->post('/api/usuarios/{id:[0-9]+}/restablecer-clave',[$usuariosController,'resetPassword']);
$app->get('/api/mi-firma',[$firmasLaboratorista,'show']);
$app->put('/api/mi-firma',[$firmasLaboratorista,'store']);
$app->delete('/api/mi-firma',[$firmasLaboratorista,'delete']);
$app->get('/api/empresas',[$empresas,'index']);
$app->get('/api/informes',[$informes,'index']);
$app->get('/api/informes/{id:[0-9]+}',[$informes,'show']);
$app->post('/api/informes',[$informes,'store']);
$app->put('/api/informes/{id:[0-9]+}',[$informes,'update']);
$app->post('/api/informes/{id:[0-9]+}/duplicar',[$informes,'duplicate']);
$app->post('/api/informes/{id:[0-9]+}/solicitar-revision',[$revisiones,'request']);
$app->post('/api/informes/{id:[0-9]+}/aprobar',[$revisiones,'approve']);
$app->post('/api/informes/{id:[0-9]+}/devolver',[$revisiones,'returnForChanges']);

$app->post('/api/correo-demo/enviar',[$correoController,'send']);

$app->get('/api/catalogo/localidades-cobro',[$catalogoOperativoController,'localidadesCobro']);
$app->post('/api/catalogo/localidades-cobro',[$catalogoOperativoController,'guardarLocalidadCobro']);
$app->get('/api/cotizaciones',[$catalogoOperativoController,'cotizaciones']);
$app->post('/api/cotizaciones',[$catalogoOperativoController,'crearCotizacion']);
$app->get('/api/cotizaciones/{id:[0-9]+}',[$catalogoOperativoController,'cotizacion']);
$app->put('/api/cotizaciones/{id:[0-9]+}/estado',[$catalogoOperativoController,'estadoCotizacion']);

$app->get('/api/catalogo/servicios/{id:[0-9]+}/historial',[$catalogoOperativoController,'historialServicio']);
$app->get('/api/catalogo/uf',[$catalogoOperativoController,'ufDiaria']);

$app->get('/api/laboratorio/catalogo',[$laboratorioController,'catalogo']);
$app->get('/api/laboratorio/materiales',[$laboratorioController,'materiales']);
$app->post('/api/laboratorio/materiales',[$laboratorioController,'crearMaterial']);
$app->get('/api/laboratorio/sujetos',[$laboratorioController,'sujetos']);
$app->post('/api/laboratorio/muestras',[$laboratorioController,'crearMuestra']);
$app->post('/api/laboratorio/puntos',[$laboratorioController,'crearPunto']);
$app->get('/api/laboratorio/resultados',[$laboratorioController,'resultados']);
$app->post('/api/laboratorio/resultados',[$laboratorioController,'registrar']);

$app->get('/api/laboratorio/tipos-material',[$laboratorioController,'tiposMaterial']);
$app->post('/api/laboratorio/tipos-material',[$laboratorioController,'crearTipoMaterial']);
$app->put('/api/laboratorio/tipos-material/{id:[0-9]+}',[$laboratorioController,'editarTipoMaterial']);
$app->post('/api/laboratorio/materiales/clasificar',[$laboratorioController,'clasificarMaterial']);

$app->get('/api/laboratorio/resultados-ot',[$laboratorioController,'resultadosOT']);

$app->get('/api/laboratorio/tareas',[$laboratorioController,'tareasOT']);
$app->post('/api/laboratorio/tareas/preparar',[$laboratorioController,'prepararTareas']);
$app->get('/api/laboratorio/tareas/resumen',[$laboratorioController,'resumenTareas']);

$app->get('/api/laboratorio/estudios-material',[$laboratorioController,'estudiosMaterial']);

$app->post('/api/laboratorio/estudios',[$laboratorioController,'crearEstudio']);
$app->post('/api/laboratorio/estudios/preparar',[$laboratorioController,'prepararEstudio']);
$app->get('/api/laboratorio/estudio',[$laboratorioController,'estudioDetalle']);
$app->get('/api/laboratorio/resultados-estudio',[$laboratorioController,'resultadosEstudio']);

$app->get('/api/laboratorio/obra',[$laboratorioController,'obraEstudios']);


// CL-003: piloto técnico independiente. No altera las rutas anteriores.
$technicalForms = new \Demo\Controllers\TechnicalFormController($db,$config);
$app->get('/api/ensayos-tecnicos/definiciones',[$technicalForms,'catalog']);
$app->post('/api/ensayos-tecnicos/calcular',[$technicalForms,'preview']);
$app->post('/api/ensayos-tecnicos/guardar',[$technicalForms,'save']);

$app->post('/api/ensayos-tecnicos/clasificar',[$technicalForms,'classification']);

$app->post('/api/ensayos-tecnicos/densidad-relativa',[$technicalForms,'relativeDensity']);

$app->post('/api/ensayos-tecnicos/cbr-proctor',[$technicalForms,'cbrProctor']);

$app->post('/api/ensayos-tecnicos/terreno',[$technicalForms,'fieldBatch']);

$app->post('/api/ensayos-tecnicos/exploracion',[$technicalForms,'exploration']);

$app->post('/api/ensayos-tecnicos/hidraulica',[$technicalForms,'water']);

$app->post('/api/ensayos-tecnicos/revision',[$technicalForms,'review']);
