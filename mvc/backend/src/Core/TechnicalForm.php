<?php
declare(strict_types=1);
namespace Demo\Core;

use InvalidArgumentException;

/** Registro de formularios inmutables. No constituye validación normativa. */
final class TechnicalForm {
    public const ID = 'S02-piloto-v1';
    public static function definition(string $id): array {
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
    public static function catalog(): array { return [self::definition(self::ID)]; }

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
                try {$data['tablas'][$t['key']][]=self::fields($t['campos'],$row);}
                catch(InvalidArgumentException $e){throw new InvalidArgumentException('Lectura '.($i+1).': '.$e->getMessage());}
            }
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
