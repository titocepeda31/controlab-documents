<?php
declare(strict_types=1);
namespace Demo\Core;

use InvalidArgumentException;

/** Registro de formularios inmutables. No constituye validación normativa. */
final class TechnicalForm {
    public const ID = 'S02-piloto-v1';
    public const GRAN = 'S01-mc2022-piloto-v1';
    public const LL = 'S03-mc2024-piloto-v1';
    public const LP = 'S04-mc2024-piloto-v1';
    public static function definition(string $id): array {
        if ($id === self::LL || $id === self::LP) return self::atterbergDefinition($id);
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
    public static function catalog(): array { return [self::definition(self::ID),self::definition(self::GRAN),self::definition(self::LL),self::definition(self::LP)]; }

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


    private static function atterbergDefinition(string $id): array {
        $ll=$id===self::LL;
        $num=static fn($key,$label,$unit,$required=true,$min=0,$max=1000000)=>['key'=>$key,'label'=>$label,'type'=>'decimal','unit'=>$unit,'required'=>$required,'min'=>$min,'max'=>$max];
        $txt=static fn($key,$label,$required=true)=>['key'=>$key,'label'=>$label,'type'=>'text','required'=>$required,'max_length'=>500];
        $select=static fn($key,$label,$options,$required=true)=>['key'=>$key,'label'=>$label,'type'=>'select','options'=>$options,'required'=>$required];
        $fields=[
            $select('estado_determinacion','Estado de la determinación',['determinado','impracticable']),
            $txt('ejecutor','Identificación del ejecutor'),$txt('balanza','Identificación de balanza'),
            $txt('horno','Identificación de horno'),
            $num('masa_bajo_05','Masa de preparación bajo 0,5 mm','g',false),
            $num('masa_porcion','Masa de porción preparada','g',false),
            $num('temperatura_preparacion','Temperatura de preparación (si se usó horno)','°C',false),
            $num('curado_h','Tiempo de curado','h',false),
            $txt('observaciones','Observaciones / motivo de imposibilidad',false)
        ];
        $rows=[$txt('capsula','Identificación de cápsula')];
        if($ll){
            array_push($fields,$txt('casagrande','Identificación del aparato Casagrande'),
                $select('accionamiento','Accionamiento',['manual','mecanico']),
                $select('acanalador','Acanalador',['Casagrande','ASTM']),
                $select('ajuste','Ajuste de curva (si determinado)',['regresion','interpolacion_local'],false),
                $txt('motivo_ajuste','Motivo de ajuste local (curva no lineal)',false));
            $rows[]=$num('golpes','Número de golpes','',true,10,45);
        } else {
            array_push($fields,$txt('patron','Identificación patrón de 3 mm'),
                $select('ll_estado','Límite líquido de la misma muestra (antecedente declarado)',['no_informado','determinado','impracticable']),
                $num('ll_declarado','LL informado en antecedente','%',false),
                $txt('ll_fuente','Referencia de registro / documento LL de la misma muestra',false));
        }
        array_push($rows,$num('masa_humeda','Cápsula + suelo húmedo','g'),$num('masa_seca','Cápsula + suelo seco','g'),$num('tara','Cápsula vacía','g'));
        return ['id'=>$id,'ensayo_codigo'=>$ll?'S03':'S04','nombre'=>$ll?'Límite líquido — piloto':'Límite plástico e IP — piloto',
            'version_esquema'=>1,'version_algoritmo'=>1,'norma'=>null,
            'referencia_consultada'=>$ll?'MC-V8 8.102.3, junio 2022 (copia edición 2024; verificar vigente)':'MC-V8 8.102.4, junio 2023 (copia edición 2024; verificar vigente)',
            'estado'=>'piloto_no_validado','sujeto'=>'muestra','campos'=>$fields,
            'tablas'=>[['key'=>'lecturas','label'=>$ll?'Determinaciones de límite líquido':'Determinaciones de límite plástico',
                'min_rows'=>$ll?5:3,'max_rows'=>$ll?20:3,'enabled_when'=>['key'=>'estado_determinacion','value'=>'determinado'],'campos'=>$rows]]];
    }
    private static function atterbergResults(string $id,array $data): array {
        $f=$data['campos'];$ll=$id===self::LL;$rows=$data['tablas']['lecturas'];
        $result=[];$points=[];$warnings=[];$repeat=false;$derived=[];
        if($f['estado_determinacion']==='impracticable'){
            if(trim((string)$f['observaciones'])==='')throw new InvalidArgumentException('Registra el motivo técnico de la imposibilidad');
            $result[$ll?'ll':'lp']=null;
            $derived['estado_limite']='impracticable';
            if($ll&&($f['ajuste']!==null||$f['motivo_ajuste']!==null))throw new InvalidArgumentException('No corresponde ajustar curva sin determinación');
        } else {
            if($f['masa_bajo_05']===null||$f['masa_bajo_05']<500||$f['masa_porcion']===null||$f['masa_porcion']<($ll?160:40)||$f['masa_porcion']>$f['masa_bajo_05']||$f['curado_h']===null)
                throw new InvalidArgumentException('Completa masas de preparación y porción, y tiempo de curado; mínimos históricos 500 g y '.($ll?160:40).' g');
            if($f['temperatura_preparacion']!==null&&$f['temperatura_preparacion']>60)throw new InvalidArgumentException('Temperatura de preparación supera 60 °C');
            $seen=[];$values=[];
            foreach($rows as $i=>$r){
                $cap=trim($r['capsula']);
                if($cap===''||isset($seen[$cap]))throw new InvalidArgumentException('Identificación de cápsulas vacía o repetida');
                $seen[$cap]=true;
                $water=$r['masa_humeda']-$r['masa_seca'];$dry=$r['masa_seca']-$r['tara'];
                if($water<0||$dry<=0)throw new InvalidArgumentException('Lectura '.($i+1).': masas inconsistentes');
                $w=100*$water/$dry;
                if(!is_finite($w))throw new InvalidArgumentException('Humedad no finita');
                $wr=round($w,1,PHP_ROUND_HALF_UP);
                $values[]=$wr;
                $p=['capsula'=>$cap,'agua_g'=>$water,'suelo_seco_g'=>$dry,'humedad_pct'=>$w,'humedad_redondeada_pct'=>$wr];
                if($ll){
                    $n=$r['golpes'];
                    if(floor($n)!==$n)throw new InvalidArgumentException('El número de golpes debe ser entero');
                    $p['golpes']=$n;
                }
                $points[]=$p;
            }
            if($ll){
                if($f['ajuste']===null)throw new InvalidArgumentException('Selecciona el ajuste de curva');
                $ns=array_column($points,'golpes');
                if(count(array_unique($ns,SORT_NUMERIC))<3||min($ns)>=25||max($ns)<=25)
                    throw new InvalidArgumentException('Piloto: requiere al menos tres cantidades distintas y puntos a ambos lados de 25 golpes');
                $xs=array_map('log10',$ns);$n=count($xs);$mx=array_sum($xs)/$n;$my=array_sum($values)/$n;
                $xx=0.0;$xy=0.0;foreach($xs as $i=>$x){$xx+=($x-$mx)**2;$xy+=($x-$mx)*($values[$i]-$my);}
                $b=$xy/$xx;$a=$my-$b*$mx;
                if($f['ajuste']==='interpolacion_local'){
                    if(trim((string)$f['motivo_ajuste'])==='')throw new InvalidArgumentException('Justifica la interpolación local');
                    // Caso no lineal: puntos más próximos que encierran 25. Si hay un punto en 25, usar su media.
                    $lower=[];$upper=[];$exact=[];
                    foreach($points as $p){$g=$p['golpes'];$w=$p['humedad_redondeada_pct'];if($g===25.0)$exact[]=$w;elseif($g<25)$lower[(int)$g][]=$w;else $upper[(int)$g][]=$w;}
                    $lo=max(array_keys($lower));$hi=min(array_keys($upper));
                    $lw=array_sum($lower[$lo])/count($lower[$lo]);$hw=array_sum($upper[$hi])/count($upper[$hi]);
                    $b=($hw-$lw)/(log10($hi)-log10($lo));$a=$lw-$b*log10($lo);
                    if($exact){$at=array_sum($exact)/count($exact);$a=$at-$b*log10(25);}
                    $derived['ajuste_local_golpes']=[$lo,$hi];$derived['punto_exacto_25']=count($exact)>0;
                }
                $raw=$a+$b*log10(25);
                if($b>=0||!is_finite($raw)||$raw<0){$repeat=true;$warnings[]='Curva sin pendiente decreciente válida. Revisar o repetir la determinación.';}
                $result['ll']=$repeat?null:round($raw,1,PHP_ROUND_HALF_UP);
                $derived['ajuste_fluidez']=['intercepto'=>$a,'pendiente'=>$b,'metodo'=>$f['ajuste'],'ll_sin_redondear'=>$raw];
            }else{
                $spread=max($values)-min($values);
                $repeat=$spread>2+1e-9;
                if($repeat)$warnings[]='Diferencia entre determinaciones mayor a 2 puntos porcentuales. Repetir todo el ensayo.';
                $result['lp']=$repeat?null:round(array_sum($values)/count($values),1,PHP_ROUND_HALF_UP);
                $result['diferencia_lp']=$spread;
            }
            $derived['estado_limite']=$repeat?'repetir':'determinado';
        }
        if(!$ll){
            $st=$f['ll_estado'];$val=$f['ll_declarado'];$source=trim((string)$f['ll_fuente']);
            if($st==='no_informado'){
                if($val!==null||$source!=='')throw new InvalidArgumentException('LL sin informar no debe tener valor ni fuente');
            }elseif($source===''||($st==='determinado'&&$val===null)||($st==='impracticable'&&$val!==null))
                throw new InvalidArgumentException('Completa antecedente de LL o justifica su imposibilidad mediante una referencia');
            $result['ip']=null;
            $derived['estado_ip']='pendiente_ll';
            if($repeat)$derived['estado_ip']='repetir_lp';
            elseif($derived['estado_limite']==='impracticable'||$st==='impracticable'){
                $result['ip']='NP';$derived['estado_ip']='no_plastico';
            }elseif($st==='determinado'){
                $d=round(round($val,1,PHP_ROUND_HALF_UP)-$result['lp'],1,PHP_ROUND_HALF_UP);
                $result['ip']=$d<0?'NP':$d;
                $derived['estado_ip']=$d<0?'no_plastico':'calculado';
            }
            if($st!=='no_informado')$warnings[]='LL declarado por el operador: verificar correspondencia de muestra y versión del antecedente; vínculo automático pendiente.';
        }
        return ['resultados'=>$result,'determinaciones'=>$points,'avisos'=>$warnings,'requiere_repeticion'=>$repeat]+$derived;
    }


    /** Perfil experimental chileno: no equivale a certificación ASTM/AASHTO. */
    public static function classify(array $curve,float $ll,float $lp): array {
        if(!is_finite($ll)||!is_finite($lp)||$lp<0||$ll<$lp||$ll>200)throw new InvalidArgumentException('Límites inconsistentes o fuera del alcance piloto');
        $p=[];foreach($curve as $r){
            $d=$r['tamiz_mm']??null;$v=$r['pasa_pct']??null;
            if(!is_numeric($d)||!is_numeric($v)||!is_finite((float)$d)||!is_finite((float)$v)||(float)$d<=0||(float)$v<0||(float)$v>100)throw new InvalidArgumentException('Curva inválida');
            $k=(string)(float)$d;if(isset($p[$k]))throw new InvalidArgumentException('Tamiz duplicado');$p[$k]=(float)$v;
        }
        uksort($p,static fn($a,$b)=>(float)$a<=>(float)$b);
        $previous=-1;foreach($p as $v){if($v<$previous-1e-8)throw new InvalidArgumentException('Curva no monótona');$previous=$v;}
        foreach(['5','2','0.5','0.08'] as $k)if(!isset($p[$k]))throw new InvalidArgumentException('Falta tamiz '.$k);
        $f=$p['0.08'];$gravel=100-$p['5'];$sand=$p['5']-$f;$ip=round($ll-$lp,1,PHP_ROUND_HALF_UP);
        $aLine=.73*($ll-20);$fine=$ip<4||$ip<$aLine?($ll<50?'ML':'MH'):($ll<50?($ip<=7?'CL-ML':'CL'):'CH');
        $diameter=static function(float $target) use($p): ?float {
            $last=null;foreach($p as $size=>$pass){$size=(float)$size;
                if(abs($pass-$target)<1e-8)return $size;
                if($last!==null&&$last[1]<$target&&$pass>$target)
                    return exp(log($last[0])+($target-$last[1])/($pass-$last[1])*(log($size)-log($last[0])));
                $last=[$size,$pass];
            }return null;
        };
        $d10=$diameter(10);$d30=$diameter(30);$d60=$diameter(60);$cu=null;$cc=null;$uscs=null;$alerts=[];
        if($d10!==null&&$d30!==null&&$d60!==null){$cu=$d60/$d10;$cc=$d30**2/($d10*$d60);}
        if($f>=50)$uscs=$fine;
        else {
            $prefix=$gravel>=$sand?'G':'S';$suffix=str_contains($fine,'-')?'CM':($fine[0]==='C'?'C':'M');
            $withFines=$suffix==='CM'?$prefix.'C-'.$prefix.'M':$prefix.$suffix;
            if($f>12)$uscs=$withFines;
            elseif($cu===null||$cc===null)$alerts[]='USCS pendiente: D10, D30 o D60 fuera del rango medido; no extrapolar.';
            else {
                $clean=$prefix.(($cu>=($prefix==='G'?4:6)&&$cc>=1&&$cc<=3)?'W':'P');
                if($f<5)$uscs=$clean;
                elseif($suffix==='CM')$alerts[]='USCS pendiente: combinación de gradación y finos CL-ML requiere revisión.';
                else $uscs=$clean.'-'.$withFines;
            }
        }
        // M145: redondear entradas a enteros para clasificación de grupo.
        $F=(int)round($f);$P10=(int)round($p['2']);$P40=(int)round($p['0.5']);$L=(int)round($ll);$I=(int)round($ip);
        if($F<=15&&$P10<=50&&$P40<=30&&$I<=6)$group='A-1-a';
        elseif($F<=25&&$P40<=50&&$I<=6)$group='A-1-b';
        // A-3 requiere no plasticidad documentada; no inferirla de IP numérico cero.
        elseif($F<=10&&$P40>=51&&$I===0){$group=null;$alerts[]='AASHTO pendiente: confirmar estado no plástico para distinguir A-3.';}
        elseif($F<=35)$group='A-2-'.($I<=10?($L<=40?4:5):($L<=40?6:7));
        else $group=$I<=10?($L<=40?'A-4':'A-5'):($L<=40?'A-6':($I<=$L-30?'A-7-5':'A-7-6'));
        $gi=null;if($group!==null){
            $t1=max(0,$F-35)*(.2+.005*($L-40));$t2=.01*max(0,$F-15)*max(0,$I-10);
            $gi=(int)round(max(0,in_array($group,['A-2-6','A-2-7'],true)?$t2:$t1+$t2));
        }
        return ['perfil'=>'CL-MOP-tamices-nominales-piloto-v1','alcance'=>'estimacion_no_normativa_suelo_mineral',
            'uscs'=>$uscs,'aashto'=>$group,'indice_grupo'=>$gi,'ll'=>$ll,'lp'=>$lp,'ip'=>$ip,'grava_pct'=>$gravel,'arena_pct'=>$sand,'finos_pct'=>$f,
            'd10_mm'=>$d10,'d30_mm'=>$d30,'d60_mm'=>$d60,'cu'=>$cu,'cc'=>$cc,'avisos'=>$alerts];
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
            if(isset($t['enabled_when'])&&$data['campos'][$t['enabled_when']['key']]!==$t['enabled_when']['value']){
                if($rows!==[])throw new InvalidArgumentException('No registrar mediciones para determinación impracticable');
                $data['tablas'][$t['key']]=[];continue;
            }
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
        if($id===self::LL||$id===self::LP){
            return ['version_payload'=>2,'definicion_id'=>$id,'version_esquema'=>1,'version_algoritmo'=>1,'norma'=>null,
                'referencia_consultada'=>$d['referencia_consultada'],'mediciones'=>$data,'alcance'=>'piloto_no_validado']+self::atterbergResults($id,$data);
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
