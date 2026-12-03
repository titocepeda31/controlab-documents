<?php
declare(strict_types=1);
namespace Demo\Controllers;

use Demo\Core\Database;
use Demo\Core\Http;
use Demo\Middleware\Security;
use Demo\Models\CatalogoOperativo;
use Demo\Models\MapaObras;
use InvalidArgumentException;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Message\ResponseInterface as Response;

/** Solo administradores y administrativos pueden alterar registros operativos. */
final class CatalogoOperativoController {
    private CatalogoOperativo $catalogo;
    private MapaObras $mapa;
    public function __construct(Database $db){$this->catalogo=new CatalogoOperativo($db);$this->mapa=new MapaObras($db);}

    public function empresas(Request $request,Response $response): Response {
        Security::requireRole('administrador','administrativo');
        $query=$request->getQueryParams();
        if(isset($query['page'])||isset($query['per_page'])||isset($query['search'])||isset($query['empresa_id']))return Http::json($response,$this->catalogo->empresasPage($query));
        return Http::json($response,['empresas'=>$this->catalogo->empresas()]);
    }
    public function crearEmpresa(Request $request,Response $response): Response {
        Security::requireRole('administrador','administrativo');Security::csrf($request);
        return Http::json($response,['id'=>$this->catalogo->createEmpresa(Http::jsonBody($request))],201);
    }
    public function editarEmpresa(Request $request,Response $response,array $args): Response {
        Security::requireRole('administrador','administrativo');Security::csrf($request);
        $id=$this->catalogo->saveEmpresa(Http::jsonBody($request),(int)$args['id']);
        return Http::json($response,['id'=>$id,'ok'=>true]);
    }
    public function obras(Request $request,Response $response): Response {
        Security::requireRole('administrador','administrativo');
        $query=$request->getQueryParams();
        if(isset($query['page'])||isset($query['per_page'])||isset($query['search'])||isset($query['empresa_id']))return Http::json($response,$this->catalogo->obrasPage($query));
        return Http::json($response,['obras'=>$this->catalogo->obras()]);
    }
    public function crearObra(Request $request,Response $response): Response {
        Security::requireRole('administrador','administrativo');Security::csrf($request);
        return Http::json($response,['id'=>$this->catalogo->saveObra(Http::jsonBody($request))],201);
    }
    public function editarObra(Request $request,Response $response,array $args): Response {
        Security::requireRole('administrador','administrativo');Security::csrf($request);
        $id=$this->catalogo->saveObra(Http::jsonBody($request),(int)$args['id']);
        return Http::json($response,['id'=>$id,'ok'=>true]);
    }
    public function personal(Request $request,Response $response): Response {
        Security::requireRole('administrador','administrativo');
        return Http::json($response,['personal'=>$this->catalogo->personal()]);
    }
    public function crearPersonal(Request $request,Response $response): Response {
        Security::requireRole('administrador','administrativo');Security::csrf($request);
        return Http::json($response,['id'=>$this->catalogo->savePersonal(Http::jsonBody($request))],201);
    }
    public function editarPersonal(Request $request,Response $response,array $args): Response {
        Security::requireRole('administrador','administrativo');Security::csrf($request);
        $id=$this->catalogo->savePersonal(Http::jsonBody($request),(int)$args['id']);
        return Http::json($response,['id'=>$id,'ok'=>true]);
    }

    public function buscarDireccion(Request $request,Response $response): Response {
        Security::requireRole('administrador','administrativo');
        $q=$request->getQueryParams()['q']??'';
        if(!is_string($q))throw new InvalidArgumentException('Búsqueda inválida');
        return Http::json($response,['resultados'=>$this->mapa->buscar($q)]);
    }

    public function guardarUbicacion(Request $request,Response $response,array $args): Response {
        Security::requireRole('administrador','administrativo');Security::csrf($request);
        $this->mapa->guardar((int)$args['id'],Http::jsonBody($request));
        return Http::json($response,['ok'=>true]);
    }
    public function servicios(Request $request,Response $response): Response {
        Security::requireRole('administrador','administrativo');
        return Http::json($response,['servicios'=>$this->catalogo->servicios()]);
    }
    public function crearServicio(Request $request,Response $response): Response {
        Security::requireRole('administrador','administrativo');Security::csrf($request);
        return Http::json($response,['id'=>$this->catalogo->saveServicio(Http::jsonBody($request),null,(int)Security::auth()['id'])],201);
    }
    public function editarServicio(Request $request,Response $response,array $args): Response {
        Security::requireRole('administrador','administrativo');Security::csrf($request);
        return Http::json($response,['id'=>$this->catalogo->saveServicio(Http::jsonBody($request),(int)$args['id'],(int)Security::auth()['id']),'ok'=>true]);
    }


    public function localidadesCobro(Request $request,Response $response): Response {
        Security::requireRole('administrador','administrativo');$search=$request->getQueryParams()['q']??'';
        if(!is_string($search))throw new InvalidArgumentException('Búsqueda inválida');
        return Http::json($response,['localidades'=>$this->catalogo->localities($search)]);
    }
    public function guardarLocalidadCobro(Request $request,Response $response): Response {
        Security::requireRole('administrador','administrativo');Security::csrf($request);
        return Http::json($response,['id'=>$this->catalogo->saveLocality(Http::jsonBody($request))],201);
    }
    public function cotizaciones(Request $request,Response $response): Response {
        Security::requireRole('administrador','administrativo');return Http::json($response,$this->catalogo->cotizaciones($request->getQueryParams()));
    }
    public function cotizacion(Request $request,Response $response,array $args): Response {
        Security::requireRole('administrador','administrativo');return Http::json($response,$this->catalogo->cotizacion((int)$args['id']));
    }
    public function crearCotizacion(Request $request,Response $response): Response {
        Security::requireRole('administrador','administrativo');Security::csrf($request);return Http::json($response,['id'=>$this->catalogo->crearCotizacion(Http::jsonBody($request))],201);
    }
    public function estadoCotizacion(Request $request,Response $response,array $args): Response {
        Security::requireRole('administrador','administrativo');Security::csrf($request);$data=Http::jsonBody($request);$this->catalogo->estadoCotizacion((int)$args['id'],(string)($data['estado']??''),(int)Security::auth()['id'],(string)($data['evidencia']??''));return Http::json($response,['ok'=>true]);
    }
    public function historialServicio(Request $request,Response $response,array $args): Response {
        Security::requireRole('administrador','administrativo');return Http::json($response,$this->catalogo->historialServicio((int)$args['id'],$request->getQueryParams()));
    }
    public function ufDiaria(Request $request,Response $response): Response {
        Security::requireRole('administrador','administrativo');return Http::json($response,['uf'=>$this->catalogo->ufDiaria()]);
    }
}
