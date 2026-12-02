<?php
declare(strict_types=1);
namespace Demo\Core;

use InvalidArgumentException;

/** Registro de formularios inmutables. No constituye validación normativa. */
final class TechnicalForm {
    public const ID = 'S02-piloto-v1';
    public const GRAN = 'S01-mc2022-piloto-v1';
    public static function definition(string $id): array {
        if ($id === self::GRAN) return self::granDefinition();
        if ($id !== self::ID) throw new InvalidArgumentException('Definición desconocida');
        $mass = static fn(string $key,string $label): array => [
            'key'=>$key,'label'=>$label,'type'=>'decimal','unit'=>'g','required'=>true,
            'min'=>0,'max'=>1000000
        ];
        return [
            'id'=>self::ID,'ensayo_codigo'=>'S02','nombre'=>'Humedad — demostración',
            'version_esquema'=>1,'version_algoritmo'=>1,'norma'=>null,
            'estado'=>'piloto_no_validado','sujeto'=>'muestra',
            'campos'=>[
                ['key'=>'observaciones','label'=>'Observaciones','type'=>'text','required'=>false,'max_length'=>500],
            ],
            'tablas'=>[[
                'key'=>'lecturas','label'=>'Lecturas de masa','min_rows'=>1,'max_rows'=>20,
                'campos'=>[
                    $mass('masa_humeda','Masa húmeda con recipiente'),
                    $mass('masa_seca','Masa seca con recipiente'),
                    $mass('tara','Masa del recipiente')
                ]
            ]]
        ];
    }
    public static function catalog(): array { return [self::definition(self::ID),self::definition(self::GRAN)]; }

    private static function granDefinition(): array {
        $n=static fn($key,$label,$unit='g',$required=true)=>['key'=>$key,'label'=>$label,'type'=>'decimal','unit'=>$unit,'required'=>$required,'min'=>0,'max'=>1000000];
        $txt=static fn($key,$label,$required=true)=>['key'=>$key,'label'=>$label,'type'=>'text','required'=>$required,'max_length'=>500];
        $table=static fn($key,$label,$series)=>['key'=>$key,'label'=>$label,'min_rows'=>count($series),'max_rows'=>count($series),
            'fixed_rows'=>array_map(static fn($s)=>['tamiz_mm'=>$s],$series),
            'campos'=>[$n('tamiz_mm','Abertura','mm'),$n('retenido_g','Masa retenida')]];
        return ['id'=>self::GRAN,'ensayo_codigo'=>'S01','nombre'=>'Granulometría de suelos — piloto',
            'version_esquema'=>1,'version_algoritmo'=>1,'norma'=>null,
            'referencia_consultada'=>'MC-V8 8.102.1, junio 2022 (copia no oficial; contraste con edición vigente pendiente)',
            'estado'=>'piloto_no_validado','sujeto'=>'muestra',
            'campos'=>[
                ['key'=>'corte_mm','label'=>'Tamaño máximo especificado (corte en mm)','type'=>'select','options'=>['10','20','25','50','80'],'required'=>true],
                $n('tamano_sobretamano_mm','Tamaño máximo observado de sobretamaño','mm',false),
                $n('a','A — masa total seca'),$n('b','B — sobretamaño'),$n('z','Z — masa a tamizar'),
                $n('c','C — fracción bajo 5 mm'),$n('d','D — fracción sobre 5 mm'),
                $n('d_lavado',"D' — grueso lavado y seco"),
                $n('c_cuarteo',"C' — porción fina cuarteada"),
                $n('c_lavado',"C'' — porción fina lavada y seca"),
                $n('fondo_grueso','Residuo del tamizado grueso'),$n('fondo_fino','Residuo del tamizado fino'),
                $txt('balanza','Identificación de balanza'),$txt('horno','Identificación de horno'),
                $txt('tamices','Identificación de juego de tamices'),$n('temperatura','Temperatura de secado registrada','°C'),
                $txt('ejecutor','Identificación del ejecutor'),$txt('observaciones','Observaciones',false)
            ],
            'tablas'=>[$table('gruesos','Fracción gruesa (5 mm y mayores)',['80','63','50','40','25','20','10','5']),
                $table('finos','Fracción fina (bajo 5 mm)',['2','0.5','0.08'])]
        ];
    }

    private static function granResults(array $data): array {
        $m=$data['campos'];$a=$m['a'];$b=$m['b'];$z=$m['z'];$c=$m['c'];$d=$m['d'];$dl=$m['d_lavado'];$cp=$m['c_cuarteo'];$cl=$m['c_lavado'];
        $cut=(float)$m['corte_mm'];
        if($a<=0||$z<=0||$c<=0||$d<=0||$dl<=0||$cl<=0||$cp<500||$cp>1000||$cp>$c||$cl>$cp||$dl>$d||$b>=$a)
            throw new InvalidArgumentException('Masas incompatibles con el alcance piloto: ambas fracciones presentes y cuarteo entre 500 y 1.000 g');
        // Igualdad conservadora a resolución de 1 g. No se presenta como tolerancia normativa.
        if(abs($a-$b-$z)>0.000001||abs($z-$c-$d)>0.000001)
            throw new InvalidArgumentException('El piloto exige cierre exacto A=B+Z y Z=C+D; revisar mediciones');
        if(($b>0&&($m['tamano_sobretamano_mm']===null||$m['tamano_sobretamano_mm']<=$cut))||($b===0.0&&$m['tamano_sobretamano_mm']!==null))
            throw new InvalidArgumentException('Revisa identificación del sobretamaño');
        $minimum=[10=>2000,20=>5000,25=>10000,50=>15000,80=>20000];
        // Se usa el corte como límite conservador de masa para este piloto; no sustituye revisión de tamaño real.
        if($a<$minimum[(int)$cut])throw new InvalidArgumentException('Masa total inferior al mínimo de referencia para el corte seleccionado');
        $coarse=$data['tablas']['gruesos'];$fine=$data['tablas']['finos'];
        $sumG=array_sum(array_column($coarse,'retenido_g'))+$m['fondo_grueso'];
        $sumF=array_sum(array_column($fine,'retenido_g'))+$m['fondo_fino'];
        $lossG=100*($dl-$sumG)/$dl;$lossF=100*($cl-$sumF)/$cl;
        $warnings=[];
        if(abs($lossG)>0.5+1e-9||abs($lossF)>3+1e-9)$warnings[]='Diferencia de masa fuera de límites de la referencia consultada. Repetir ensayo.';
        // No clamping ni normalización artificial de masas.
        $curve=[];$pass=100.0;$den=$c+$d;
        foreach(array_merge($coarse,$fine) as $i=>$row){
            $s=$row['tamiz_mm'];$mi=$row['retenido_g'];
            if($s>=$cut&&$mi>0)throw new InvalidArgumentException('Material retenido incompatible con el corte especificado');
            $r=($i<count($coarse)?$mi:($c/$cp)*$mi)*100/$den;
            $pass-=$r;
            if($pass < -1e-9 || $pass > 100+1e-9)throw new InvalidArgumentException('Balance granulométrico inválido');
            if(abs($pass)<1e-9)$pass=0.0;
            if($s<=$cut)$curve[]=['tamiz_mm'=>$s,'retenido_g'=>$mi,'retenido_pct'=>$r,'pasa_pct'=>$pass,'pasa_redondeado'=>round($pass,0,PHP_ROUND_HALF_UP)];
        }
        $results=['sobretamano_pct'=>100*$b/$a,'diferencia_gruesa_pct'=>$lossG,'diferencia_fina_pct'=>$lossF];
        foreach($curve as $row)if(in_array($row['tamiz_mm'],[5.0,0.08],true))$results[$row['tamiz_mm']===5.0?'pasa_5':'pasa_008']=$row['pasa_pct'];
        return ['resultados'=>$results,'curva'=>$curve,'avisos'=>$warnings,'requiere_repeticion'=>count($warnings)>0];
    }

    private static function fields(array $definition,array $values): array {
        $known=array_column($definition,'key');
        if(array_diff(array_keys($values),$known)) throw new InvalidArgumentException('Campos desconocidos');
        $out=[];
        foreach($definition as $f) {
            $k=$f['key']; $v=$values[$k]??null;
            if($v===null||$v==='') {
                if($f['required']) throw new InvalidArgumentException('Falta '.$f['label']);
                $out[$k]=null; continue;
            }
            if($f['type']==='decimal') {
                if(!is_int($v)&&!is_float($v)&&!(is_string($v)&&preg_match('/^\d+(?:[.,]\d+)?$/D',$v)))
                    throw new InvalidArgumentException('Número inválido: '.$f['label']);
                $n=(float)str_replace(',','.',(string)$v);
                if(!is_finite($n)||$n<$f['min']||$n>$f['max']) throw new InvalidArgumentException('Valor fuera del rango piloto: '.$f['label']);
                $out[$k]=$n;
            } elseif($f['type']==='text') {
                if(!is_string($v)||strlen($v)>$f['max_length']*4||mb_strlen($v)>$f['max_length'])
                    throw new InvalidArgumentException('Texto inválido: '.$f['label']);
                $out[$k]=trim($v);
            } elseif($f['type']==='select') {
                if(!is_string($v)||!in_array($v,$f['options'],true)) throw new InvalidArgumentException('Opción inválida: '.$f['label']);
                $out[$k]=$v;
            } else throw new \LogicException('Tipo sin implementación');
        }
        return $out;
    }
    public static function calculate(string $id,array $input): array {
        $d=self::definition($id);
        if(array_diff(array_keys($input),['campos','tablas'])) throw new InvalidArgumentException('Estructura desconocida');
        $fields=$input['campos']??[]; $tables=$input['tablas']??[];
        if(!is_array($fields)||!is_array($tables)||array_diff(array_keys($tables),array_column($d['tablas'],'key')))
            throw new InvalidArgumentException('Estructura inválida');
        $data=['campos'=>self::fields($d['campos'],$fields),'tablas'=>[]];
        foreach($d['tablas'] as $t) {
            $rows=$tables[$t['key']]??null;
            if(!is_array($rows)||!array_is_list($rows)||count($rows)<$t['min_rows']||count($rows)>$t['max_rows'])
                throw new InvalidArgumentException('Cantidad de lecturas inválida');
            foreach($rows as $i=>$row) {
                if(!is_array($row)) throw new InvalidArgumentException('Lectura inválida');
                try {
                    $normalized=self::fields($t['campos'],$row);
                    if(isset($t['fixed_rows']) && (float)$t['fixed_rows'][$i]['tamiz_mm']!==$normalized['tamiz_mm'])throw new InvalidArgumentException('Tamiz no corresponde a la serie fija');
                    $data['tablas'][$t['key']][]=$normalized;
                }
                catch(InvalidArgumentException $e){throw new InvalidArgumentException('Lectura '.($i+1).': '.$e->getMessage());}
            }
        }
        if($id===self::GRAN){
            $derived=self::granResults($data);
            return ['version_payload'=>2,'definicion_id'=>$id,'version_esquema'=>1,'version_algoritmo'=>1,'norma'=>null,
                'referencia_consultada'=>$d['referencia_consultada'],'mediciones'=>$data,'alcance'=>'piloto_no_validado']+$derived;
        }
        $results=[];
        foreach($data['tablas']['lecturas'] as $i=>$r) {
            if($r['masa_seca']<=$r['tara']||$r['masa_humeda']<$r['masa_seca'])
                throw new InvalidArgumentException('Lectura '.($i+1).': masas inconsistentes');
            $h=100*($r['masa_humeda']-$r['masa_seca'])/($r['masa_seca']-$r['tara']);
            if(!is_finite($h)) throw new InvalidArgumentException('Resultado no finito');
            $results['humedad_'.($i+1)]=$h;
        }
        return ['version_payload'=>2,'definicion_id'=>$id,'version_esquema'=>$d['version_esquema'],
            'version_algoritmo'=>$d['version_algoritmo'],'norma'=>null,
            'mediciones'=>$data,'resultados'=>$results,'alcance'=>'piloto_no_validado'];
    }
}
