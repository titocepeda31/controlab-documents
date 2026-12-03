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
    public const PN='S09-mc2022-piloto-v1';
    public const PM='S10-mc2022-piloto-v1';
    public const DMIN='S11-mc2022-piloto-v1';
    public const DMAX='S12-mc2022-piloto-v1';
    public const CBR='S13-mc2022-piloto-v1';
    public static function definition(string $id): array {
        if($id===self::CBR)return self::cbrDefinition();
        if(in_array($id,[self::PN,self::PM,self::DMIN,self::DMAX],true))return self::densityDefinition($id);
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
    public static function catalog(): array { return [self::definition(self::ID),self::definition(self::GRAN),self::definition(self::LL),self::definition(self::LP),self::definition(self::PN),self::definition(self::PM),self::definition(self::DMIN),self::definition(self::DMAX),self::definition(self::CBR)]; }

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


    private static function densityDefinition(string $id): array {
        $proctor=in_array($id,[self::PN,self::PM],true);$max=$id===self::DMAX;
        $num=static fn($key,$label,$unit,$required=true,$min=0,$max=1000000)=>['key'=>$key,'label'=>$label,'type'=>'decimal','unit'=>$unit,'required'=>$required,'min'=>$min,'max'=>$max];
        $txt=static fn($key,$label,$required=true)=>['key'=>$key,'label'=>$label,'type'=>'text','required'=>$required,'max_length'=>500];
        $sel=static fn($key,$label,$options)=>['key'=>$key,'label'=>$label,'type'=>'select','options'=>$options,'required'=>true];
        $common=[$txt('ejecutor','Identificación del ejecutor'),$txt('molde','Identificación del molde'),$txt('calibracion','Referencia de calibración vigente del molde'),
            $txt('balanza','Identificación de balanza'),$txt('horno','Identificación de horno'),
            $num('volumen_cm3','Volumen calibrado','cm³',true,1),$num('tara_molde_g','Masa del molde vacío','g',true,1),
            $txt('observaciones','Observaciones',false)];
        if($proctor){
            $fields=array_merge($common,[$sel('metodo','Método seleccionado',['A','B','C','D']),
                $txt('pison','Identificación del pisón'),$num('masa_pison_g','Masa del pisón','g',true,1),
                $num('caida_mm','Altura de caída','mm',true,1),$num('capas','Capas','',true,1,10),$num('golpes','Golpes por capa','',true,1,100),
                $num('masa_preparada_g','Masa de muestra preparada','g',true,1),$num('retenido_corte_pct','Retenido en tamiz de corte (5 o 20 mm)','%',true,0,100),
                $sel('tratamiento_gruesos','Tratamiento del retenido',['sin_retenido','descarte','reemplazo_D']),$txt('detalle_gruesos','Detalle de descarte / reemplazo',false)]);
            $rows=[$num('molde_humedo_g','Molde + suelo compactado','g',true,1),$num('agua_agregada_g','Agua añadida','g',false),$num('curado_h','Curado','h')];
            foreach([1,2] as $i){
                $rows[]=$txt('capsula_'.$i,'Cápsula '.$i);
                foreach(['humeda'=>'Cápsula + húmedo','seca'=>'Cápsula + seco','tara'=>'Cápsula vacía'] as $key=>$label)$rows[]=$num($key.'_'.$i,$label.' '.$i,'g');
            }
            $code=$id===self::PN?'S09':'S10';$name=$id===self::PN?'Proctor normal':'Proctor modificado';$ref=$id===self::PN?'8.102.6':'8.102.7';
        }else{
            $fields=array_merge($common,[$sel('tamano_nominal_mm','Tamaño máximo nominal',['5','10','20','25','40','50','63','80']),
                $sel('molde_nominal_l','Capacidad nominal del molde',['2.8','14.2']),
                $num('masa_preparada_g','Masa de muestra seca preparada','g',true,1),
                $num('finos_0075_pct','Pasante 0,075 mm (medido, no estimar desde 0,080)','%',true,0,100),
                $num('ip','Índice de plasticidad','%',true,0,100),
                $txt('antecedente_suelo','Referencia de granulometría / plasticidad'),
                $sel('suelo_aplicable','Suelo no cohesivo, no cementado y de flujo libre',['confirmado','no_confirmado'])]);
            if(!$max){
                $fields[]=$sel('llenado','Método de llenado',['embudo_13','embudo_25','poruna','pala']);
                $fields[]=$sel('consistencia','Consistencia de repeticiones revisada por operador',['confirmada','pendiente']);
                $rows=[$num('molde_seco_g','Molde + suelo seco','g',true,1)];
            }else{
                array_push($fields,$sel('condicion','Método de vibración',['seco','humedo']),
                    $txt('mesa','Identificación mesa vibratoria'),$txt('calibre','Identificación calibre'),
                    $num('area_cm2','Área transversal calibrada','cm²',true,1),
                    $num('li_mm','Lectura inicial calibrada Li','mm'),
                    $txt('seleccion_metodo','Antecedente de comparación seco/húmedo o justificación'),
                    $sel('comparacion','Comparación seco/húmedo revisada',['confirmada','pendiente']));
                $rows=[$num('masa_seca_g','Masa neta seca del suelo','g',true,1),
                    $num('lf_1_mm','Lectura final lado 1','mm'),$num('lf_2_mm','Lectura final lado 2','mm'),
                    $sel('frecuencia_hz','Frecuencia',['50','60']),$num('amplitud_mm','Doble amplitud','mm',true,.001,10),
                    $num('vibracion_min','Duración de vibración','min',true,.01,100),
                    $num('intensidad_llenado_mm','Doble amplitud de llenado (método húmedo)','mm',false),
                    $num('llenado_min','Duración de llenado húmedo','min',false),
                    $num('remojo_min','Tiempo de remojo (si partió seco)','min',false)];
            }
            $code=$max?'S12':'S11';$name=$max?'Densidad seca máxima por vibración':'Densidad seca mínima';$ref='8.102.8';
        }
        return ['id'=>$id,'ensayo_codigo'=>$code,'nombre'=>$name.' — piloto','version_esquema'=>1,'version_algoritmo'=>1,'norma'=>null,
            'referencia_consultada'=>'MC-V8 '.$ref.', junio 2022 (copia edición 2024; verificar método vigente)',
            'estado'=>'piloto_no_validado','sujeto'=>'muestra','campos'=>$fields,
            'tablas'=>[['key'=>'lecturas','label'=>$proctor?'Determinaciones de compactación':'Determinaciones de densidad','min_rows'=>$proctor?5:3,'max_rows'=>20,'campos'=>$rows]]];
    }
    private static function densityResults(string $id,array $data): array {
        $f=$data['campos'];$rows=$data['tablas']['lecturas'];$warnings=[];$repeat=false;
        $v=$f['volumen_cm3'];$tare=$f['tara_molde_g'];$pts=[];$values=[];
        $roundDensity=static fn($d)=>round($d/10,0,PHP_ROUND_HALF_UP)*10;
        if(in_array($id,[self::PN,self::PM],true)){
            $small=in_array($f['metodo'],['A','C'],true);$normal=$id===self::PN;
            if($v<($small?936:2103)||$v>($small?952:2145)||$f['masa_preparada_g']<($small?15000:30000))
                throw new InvalidArgumentException('Revisa capacidad calibrada y masa mínima para el método');
            if($f['capas']!==($normal?3.0:5.0)||$f['golpes']!==($small?25.0:56.0))
                throw new InvalidArgumentException('Capas o golpes incompatibles con método');
            if(abs($f['masa_pison_g']-($normal?2500:4500))>($normal?10:20)||abs($f['caida_mm']-($normal?305:460))>2)
                $warnings[]='Revisar masa del pisón y caída; parámetros fuera de perfil nominal piloto.';
            if(($f['retenido_corte_pct']===0.0)!==($f['tratamiento_gruesos']==='sin_retenido')||($f['tratamiento_gruesos']==='reemplazo_D'&&$f['metodo']!=='D')||($f['retenido_corte_pct']>0&&trim((string)$f['detalle_gruesos'])===''))
                throw new InvalidArgumentException('Completa tratamiento del material retenido; reemplazo solo en método D');
            if($f['tratamiento_gruesos']==='reemplazo_D')$warnings[]='Reemplazo de gruesos declarado: revisión técnica de masas y fracciones pendiente.';
            $previous=-1;
            foreach($rows as $i=>$r){
                $mass=$r['molde_humedo_g']-$tare;
                if($mass<=0)throw new InvalidArgumentException('Masa compactada inválida en lectura '.($i+1));
                $ws=[];
                foreach([1,2] as $j){
                    $dry=$r['seca_'.$j]-$r['tara_'.$j];$water=$r['humeda_'.$j]-$r['seca_'.$j];
                    if($dry<=0||$water<0)throw new InvalidArgumentException('Masas de humedad incoherentes en lectura '.($i+1));
                    $ws[]=round(100*$water/$dry,1,PHP_ROUND_HALF_UP);
                }
                if($r['capsula_1']===$r['capsula_2'])throw new InvalidArgumentException('Identifica dos cápsulas distintas');
                $w=array_sum($ws)/2;
                if(!is_finite($w)||$w>200||$w<=$previous)throw new InvalidArgumentException('Registra humedades crecientes y dentro del alcance piloto');
                $previous=$w;$wet=1000*$mass/$v;$dry=$wet/(1+$w/100);
                if($dry>4000)throw new InvalidArgumentException('Densidad incompatible con alcance piloto, revisar unidades');
                $pts[]=['lectura'=>$i+1,'humedad_1_pct'=>$ws[0],'humedad_2_pct'=>$ws[1],'diferencia_humedad_pct'=>abs($ws[0]-$ws[1]),'humedad_pct'=>$w,'masa_suelo_g'=>$mass,'densidad_humeda_kg_m3'=>$wet,'densidad_seca_kg_m3'=>$dry,
                    'densidad_humeda_redondeada_kg_m3'=>$roundDensity($wet),'densidad_seca_redondeada_kg_m3'=>$roundDensity($roundDensity($wet)/(1+$w/100))];
                $values[]=$dry;
            }
            $peak=max($values);$k=array_search($peak,$values,true);$n=count($values);
            $wetValues=array_column($pts,'densidad_humeda_kg_m3');
            if($k===0||$k===$n-1||$wetValues[$n-1]>=max(array_slice($wetValues,0,-1))){
                $repeat=true;$warnings[]='No se delimita el máximo seco o falta descenso de densidad húmeda. Añadir determinaciones.';
            }
            $opt=null;$dmcs=null;$fit=null;
            if(!$repeat){
                [$l,$m,$r]=[$pts[$k-1],$pts[$k],$pts[$k+1]];
                $x1=$l['humedad_pct'];$x2=$m['humedad_pct'];$x3=$r['humedad_pct'];
                $y1=$l['densidad_seca_kg_m3'];$y2=$m['densidad_seca_kg_m3'];$y3=$r['densidad_seca_kg_m3'];
                $s1=($y2-$y1)/($x2-$x1);$s2=($y3-$y2)/($x3-$x2);$a=($s2-$s1)/($x3-$x1);
                if($a<0){$vertex=($x1+$x2)/2-$s1/(2*$a);
                    $yv=$y1+$s1*($vertex-$x1)+$a*($vertex-$x1)*($vertex-$x2);
                    if($vertex>=$x1&&$vertex<=$x3&&$yv>=$peak-1e-8&&$yv<=4000){$opt=round($vertex,2);$dmcs=$roundDensity($yv);$fit=['humedad_pct'=>$vertex,'densidad_seca_kg_m3'=>$yv,'puntos'=>[$k,$k+1,$k+2]];}
                }
                if($fit===null){$repeat=true;$warnings[]='Curva sin máximo interior válido; revisar determinaciones.';}
            }
            $warnings[]='Pico estimado por parábola local de tres puntos; método de ajuste piloto, requiere revisión técnica. No es referencia aprobada.';
            return ['resultados'=>['maximo_medido_kg_m3'=>$roundDensity($peak),'humedad_maximo_medido_pct'=>$pts[$k]['humedad_pct'],'dmcs'=>$dmcs,'ho'=>$opt],
                'unidades'=>['maximo_medido_kg_m3'=>'kg/m³','humedad_maximo_medido_pct'=>'%','dmcs'=>'kg/m³','ho'=>'%'],
                'compactacion'=>$pts,'pico_estimado'=>$fit,'avisos'=>$warnings,'requiere_repeticion'=>$repeat];
        }
        $max=$id===self::DMAX;$size=(int)$f['tamano_nominal_mm'];$small=$size<=20;
        if($f['suelo_aplicable']!=='confirmado'||$f['finos_0075_pct']>15||$f['ip']>6)throw new InvalidArgumentException('Material fuera del alcance histórico de 8.102.8');
        if($f['molde_nominal_l']!==($small?'2.8':'14.2')||($small?($v<2500||$v>3100):($v<13000||$v>15500))||$f['masa_preparada_g']<($small?10000:35000))
            throw new InvalidArgumentException('Revisa molde y masa preparada según tamaño nominal (rango volumétrico piloto)');
        if(!$max){
            $expected=$size===5?['embudo_13']:($size===10?['embudo_25']:($size>=50?['poruna','pala']:['poruna']));
            if(!in_array($f['llenado'],$expected,true))throw new InvalidArgumentException('Aparato de llenado incompatible con tamaño nominal');
            foreach($rows as $i=>$r){
                $mass=$r['molde_seco_g']-$tare;if($mass<=0)throw new InvalidArgumentException('Masa seca inválida');
                $d=1000*$mass/$v;if($d>4000)throw new InvalidArgumentException('Revisa unidades de densidad');
                $values[]=$d;$pts[]=['lectura'=>$i+1,'masa_suelo_g'=>$mass,'volumen_cm3'=>$v,'densidad_seca_kg_m3'=>$d];
            }
            $repeat=$f['consistencia']!=='confirmada';
            if($repeat)$warnings[]='Falta confirmar consistencia de las repeticiones; no asignar densidad mínima.';
        }else{
            foreach($rows as $i=>$r){
                $lf=round(($r['lf_1_mm']+$r['lf_2_mm'])/2,2,PHP_ROUND_HALF_UP);
                $vc=round($v-($f['li_mm']-$lf)*$f['area_cm2']/10,0,PHP_ROUND_HALF_UP);
                if($vc<=0||$vc>$v)throw new InvalidArgumentException('Volumen compactado incoherente en lectura '.($i+1));
                $d=1000*$r['masa_seca_g']/$vc;if($d>4000)throw new InvalidArgumentException('Revisa unidades de densidad');
                $wet=$f['condicion']==='humedo';
                if($wet&&($r['intensidad_llenado_mm']===null||$r['llenado_min']===null))throw new InvalidArgumentException('Método húmedo requiere registrar intensidad y tiempo de llenado');
                if(!$wet&&($r['intensidad_llenado_mm']!==null||$r['llenado_min']!==null||$r['remojo_min']!==null))throw new InvalidArgumentException('No corresponde información de llenado húmedo');
                $hz=$r['frecuencia_hz'];if(abs($r['amplitud_mm']-($hz==='50'?.48:.33))>1e-8||abs($r['vibracion_min']-($hz==='50'?10:8))>1e-8)$warnings[]='Lectura '.($i+1).': vibración diferente del perfil histórico nominal; revisar justificación.';
                if($wet&&($r['llenado_min']!==($small?3.0:6.0)||($r['remojo_min']!==null&&$r['remojo_min']<30)))$warnings[]='Lectura '.($i+1).': revisar llenado o remojo del método húmedo.';
                $values[]=$d;$pts[]=['lectura'=>$i+1,'masa_suelo_g'=>$r['masa_seca_g'],'lf_promedio_mm'=>$lf,'volumen_cm3'=>$vc,'densidad_seca_kg_m3'=>$d];
            }
            $avg=array_sum($values)/count($values);
            if(max(array_map(static fn($d)=>100*abs($d-$avg)/$avg,$values))>2+1e-9){$repeat=true;$warnings[]='Diferencia respecto al promedio supera 2%; repetir determinaciones.';}
            if($f['comparacion']!=='confirmada')$warnings[]='Comparación seco/húmedo pendiente. No utilizar como referencia aprobada.';
        }
        $resultKey=$max?'dmax':'dmin';$selected=$max?max($values):min($values);
        return ['resultados'=>[$resultKey=>$repeat?null:$roundDensity($selected)],'unidades'=>[$resultKey=>'kg/m³'],'lecturas_densidad'=>$pts,
            'avisos'=>$warnings,'requiere_repeticion'=>$repeat];
    }
    public static function relativeDensity(float $min,float $max,float $field): array {
        if(!is_finite($min)||!is_finite($max)||!is_finite($field)||$min<=0||$max<=$min||$field<=0||$max>4000||$field>4000)
            throw new InvalidArgumentException('Densidades inválidas; usar kg/m³ y máxima mayor que mínima');
        $dr=100*$max*($field-$min)/($field*($max-$min));
        return ['densidad_minima_kg_m3'=>$min,'densidad_maxima_kg_m3'=>$max,'densidad_terreno_kg_m3'=>$field,
            'densidad_relativa_pct'=>$dr,'avisos'=>$field<$min||$field>$max?['Densidad en terreno fuera del intervalo de referencia; revisar. No se recorta el porcentaje.']:[],
            'alcance'=>'piloto_no_validado'];
    }



    private const CBR_DEPTHS=[0.64,1.27,1.91,2.54,3.18,3.81,4.45,5.08,7.62,10.16,12.7];
    private static function cbrDefinition():array {
        $num=static fn($key,$label,$unit,$required=true,$min=0,$max=1000000)=>['key'=>$key,'label'=>$label,'type'=>'decimal','unit'=>$unit,'required'=>$required,'min'=>$min,'max'=>$max];
        $txt=static fn($key,$label,$required=true)=>['key'=>$key,'label'=>$label,'type'=>'text','required'=>$required,'max_length'=>500];
        $sel=static fn($key,$label,$options)=>['key'=>$key,'label'=>$label,'type'=>'select','options'=>$options,'required'=>true];
        $fields=[$num('proctor_id','ID resultado Proctor guardado (obligatorio para guardar CBR)','',false,1,9007199254740991),
            $sel('energia','Energía Proctor',['normal','modificado']),$sel('metodo','Método Proctor',['B','D']),
            $num('dmcs','DMCS de referencia','kg/m³',true,1,4000),$num('ho','Humedad óptima de referencia','%',true,0,200),
            $num('objetivo_pct','Densidad objetivo (% de DMCS)','%',true,90,100),
            $sel('grupo','Grupo AASHTO declarado',['A-1-a','A-1-b','A-2-4','A-2-5','A-2-6','A-2-7','A-3','A-4','A-5','A-6','A-7-5','A-7-6']),
            $txt('grupo_fuente','Fuente de clasificación de la muestra'),$txt('ejecutor','Ejecutor'),$txt('prensa','Identificación prensa'),
            $txt('calibracion','Referencia calibración carga y desplazamiento'),$txt('balanza','Balanza'),$txt('horno','Horno'),
            $txt('pison','Pisón utilizado'),$num('diametro_piston_mm','Diámetro del pistón','mm',true,49.2,50),
            $txt('sobrecarga_fuente','Especificación / justificación de sobrecarga'),$num('capacidad_n','Capacidad del dispositivo de carga','N',true,1),
            $txt('observaciones','Observaciones',false)];
        $rows=[$txt('probeta','Identificación probeta'),$txt('molde','Molde y referencia calibración'),$num('volumen_cm3','Volumen calibrado','cm³',true,1900,2300),
            $num('tara_g','Tara molde / conjunto','g',true,1),$num('masa_compactada_g','Conjunto + suelo compactado antes de inmersión','g',true,1),
            $num('masa_inmersa_g','Mismo conjunto + suelo después de drenaje','g',true,1),$num('capas','Capas','',true,1,10),
            $num('golpes','Golpes por capa','',true,1,100),$num('curado_h','Curado','h'),$num('sobrecarga_kg','Sobrecarga (inmersión y penetración)','kg',true,4.54,100),
            $num('inmersion_h','Inmersión','h',true,96,96),$num('drenaje_min','Drenaje','min',true,15,15),
            $num('exp_ini_mm','Lectura expansión inicial','mm'),$num('exp_fin_mm','Lectura expansión final','mm'),
            $sel('sentido_expansion','Sentido del dial al aumentar altura',['creciente','decreciente']),
            $num('asiento_n','Carga de asiento (cero de curva)','N',true,0,45),$num('velocidad_mm_min','Velocidad de penetración','mm/min',true,1.27,1.27),
            $num('origen_mm','Desplazamiento del origen revisado (0 si no requiere)','mm',true,0,7.62),
            $txt('correccion','Justificación del origen / tangente revisada',false)];
        foreach(['antes'=>'Antes de compactar','despues'=>'Final de compactación','final'=>'Después de penetración (totalidad de probeta)'] as $k=>$label){
            foreach(['humeda'=>'Masa húmeda + recipiente','seca'=>'Masa seca + recipiente','tara'=>'Tara recipiente'] as $suffix=>$part)$rows[]=$num($k.'_'.$suffix,$label.' — '.$part,'g');
        }
        foreach(self::CBR_DEPTHS as $i=>$depth)$rows[]=$num('carga_'.($i+1),'Carga neta a '.$depth.' mm','N');
        $rows[]=$num('pico_adicional_n','Carga máxima adicional entre lecturas (si existe)','N',false);
        $rows[]=$num('pico_adicional_mm','Penetración de máximo adicional','mm',false,0,12.7);
        return ['id'=>self::CBR,'ensayo_codigo'=>'S13','nombre'=>'CBR con inmersión — piloto','version_esquema'=>1,'version_algoritmo'=>1,'norma'=>null,
            'referencia_consultada'=>'MC-V8 8.102.11 junio 2022, variante inmersión 96 h; cambios 2025 pendientes de contraste',
            'estado'=>'piloto_no_validado','sujeto'=>'muestra','campos'=>$fields,'tablas'=>[['key'=>'lecturas','label'=>'Probetas CBR (una sección por probeta)','min_rows'=>3,'max_rows'=>5,'campos'=>$rows]]];
    }
    private static function cbrResults(array $data):array {
        $f=$data['campos'];$rows=$data['tablas']['lecturas'];$points=[];$warnings=[];$ids=[];$energies=[];$repeat=false;
        if($f['proctor_id']!==null&&floor($f['proctor_id'])!==$f['proctor_id'])throw new InvalidArgumentException('ID Proctor debe ser entero');
        $area=M_PI*$f['diametro_piston_mm']**2/4;
        $wcalc=static function(array $r,string $k):float{
            $net=$r[$k.'_seca']-$r[$k.'_tara'];$water=$r[$k.'_humeda']-$r[$k.'_seca'];
            if($net<=0||$water<0)throw new InvalidArgumentException('Masas de humedad incoherentes: '.$k);
            if($k!=='final'&&$r[$k.'_humeda']-$r[$k.'_tara']<500)throw new InvalidArgumentException('Muestra de humedad antes/final compactación inferior a 500 g');
            $w=100*$water/$net;if(!is_finite($w)||$w>200)throw new InvalidArgumentException('Humedad fuera de alcance piloto');
            return $w;
        };
        $target=$f['dmcs']*$f['objetivo_pct']/100;
        foreach($rows as $i=>$r){
            if(trim($r['probeta'])===''||isset($ids[$r['probeta']]))throw new InvalidArgumentException('Identificador de probeta vacío o repetido');
            $ids[$r['probeta']]=true;
            if($r['capas']!==($f['energia']==='normal'?3.0:5.0)||floor($r['golpes'])!==$r['golpes'])throw new InvalidArgumentException('Capas o golpes incompatibles con energía');
            $energies[(int)$r['golpes']]=true;
            $before=$r['masa_compactada_g']-$r['tara_g'];$after=$r['masa_inmersa_g']-$r['tara_g'];
            if($before<=0||$after<=0)throw new InvalidArgumentException('Masas de probeta incoherentes');
            $w1=$wcalc($r,'antes');$w2=$wcalc($r,'despues');$w3=$wcalc($r,'final');
            $dry=1000*$before/$r['volumen_cm3']/(1+($w1+$w2)/200);
            $dryAfter=1000*$after/$r['volumen_cm3']/(1+$w3/100);
            if($dry>4000||$dryAfter>4000)throw new InvalidArgumentException('Densidad fuera del alcance piloto');
            $exp=($r['exp_fin_mm']-$r['exp_ini_mm'])*($r['sentido_expansion']==='creciente'?1:-1);
            $ratio=100*$dry/$f['dmcs'];
            if($ratio<90-1e-8||$ratio>100+1e-8){$warnings[]='Probeta '.$r['probeta'].': densidad fuera del rango 90–100% DMCS.';$repeat=true;}
            if($exp<0)$warnings[]='Probeta '.$r['probeta'].': cambio de altura negativo; revisar dial.';
            if($r['origen_mm']>0&&trim((string)$r['correccion'])==='')throw new InvalidArgumentException('Justifica corrección del origen');
            $curve=[['penetracion_mm'=>0.0,'carga_n'=>0.0,'tension_mpa'=>0.0]];
            foreach(self::CBR_DEPTHS as $j=>$depth){
                $load=$r['carga_'.($j+1)];if($load>$f['capacidad_n'])throw new InvalidArgumentException('Carga superior a capacidad declarada');
                $curve[]=['penetracion_mm'=>$depth,'carga_n'=>$load,'tension_mpa'=>round($load/$area,1,PHP_ROUND_HALF_UP)];
            }
            if(($r['pico_adicional_n']===null)!==($r['pico_adicional_mm']===null))throw new InvalidArgumentException('Completa carga y penetración del máximo adicional');
            if($r['pico_adicional_n']!==null){
                if($r['pico_adicional_n']>$f['capacidad_n']||$r['pico_adicional_n']<max(array_column($curve,'carga_n'))||$r['pico_adicional_mm']<=0||$r['pico_adicional_mm']>=12.7)throw new InvalidArgumentException('Máximo adicional incompatible');
                foreach($curve as $p)if(abs($p['penetracion_mm']-$r['pico_adicional_mm'])<1e-8)throw new InvalidArgumentException('Máximo adicional coincide con lectura fija');
                $curve[]=['penetracion_mm'=>$r['pico_adicional_mm'],'carga_n'=>$r['pico_adicional_n'],'tension_mpa'=>round($r['pico_adicional_n']/$area,1,PHP_ROUND_HALF_UP)];
                usort($curve,static fn($a,$b)=>$a['penetracion_mm']<=>$b['penetracion_mm']);
            }
            $at=static function(float $x)use($curve):?float{
                $prev=null;foreach($curve as $p){
                    $px=$p['penetracion_mm'];$py=$p['tension_mpa'];
                    if(abs($px-$x)<1e-8)return $py;
                    if($prev!==null&&$prev['penetracion_mm']<$x&&$px>$x)return $prev['tension_mpa']+($py-$prev['tension_mpa'])*($x-$prev['penetracion_mm'])/($px-$prev['penetracion_mm']);
                    $prev=$p;
                }return null;
            };
            $s25=$at(2.54+$r['origen_mm']);$s50=$at(5.08+$r['origen_mm']);
            $c25=$s25===null?null:100*$s25/6.9;$c50=$s50===null?null:100*$s50/10.3;
            $selected=null;$choice=null;
            if($c25===null||$c50===null){$repeat=true;$warnings[]='Probeta '.$r['probeta'].': penetración corregida fuera de datos; no extrapolar en piloto.';}
            elseif(in_array($f['grupo'],['A-1-a','A-1-b','A-2-4','A-2-6'],true)){$selected=$c50;$choice='5,08';}
            elseif(in_array($f['grupo'],['A-3','A-2-5','A-2-7'],true)){$selected=max($c25,$c50);$choice=$c25>=$c50?'2,54':'5,08';}
            elseif($c50>$c25+1e-9){$repeat=true;$warnings[]='Probeta '.$r['probeta'].': CBR 5,08 supera 2,54; requiere ensayo de chequeo.';}
            else{$selected=$c25;$choice='2,54';}
            $points[]=['probeta'=>$r['probeta'],'golpes'=>$r['golpes'],'humedad_antes_pct'=>$w1,'humedad_despues_pct'=>$w2,'humedad_final_pct'=>$w3,
                'densidad_seca_kg_m3'=>$dry,'densidad_seca_despues_kg_m3'=>$dryAfter,'compactacion_pct'=>$ratio,'expansion_pct'=>100*$exp/116.4,
                'cbr_254_pct'=>$c25,'cbr_508_pct'=>$c50,'cbr_seleccionado_pct'=>$selected,'penetracion_elegida_mm'=>$choice,'origen_mm'=>$r['origen_mm'],'curva'=>$curve];
        }
        if(count($energies)<3)throw new InvalidArgumentException('Se requieren al menos tres energías distintas');
        usort($points,static fn($a,$b)=>$a['densidad_seca_kg_m3']<=>$b['densidad_seca_kg_m3']);
        $cbrTarget=null;$prev=null;
        if(!$repeat){
            foreach($points as $p){
                if($prev!==null&&abs($p['densidad_seca_kg_m3']-$prev['densidad_seca_kg_m3'])<1e-8){$repeat=true;$warnings[]='Densidades repetidas; requiere revisión.';break;}
                if($prev!==null&&$p['cbr_seleccionado_pct']<$prev['cbr_seleccionado_pct']){$repeat=true;$warnings[]='Curva CBR-densidad no creciente; revisar.';break;}
                $prev=$p;
            }
            if(!$repeat){
                $prev=null;foreach($points as $p){
                    $x=$p['densidad_seca_kg_m3'];$y=$p['cbr_seleccionado_pct'];
                    if(abs($x-$target)<1e-8){$cbrTarget=$y;break;}
                    if($prev!==null&&$prev['densidad_seca_kg_m3']<$target&&$x>$target){
                        $cbrTarget=$prev['cbr_seleccionado_pct']+($y-$prev['cbr_seleccionado_pct'])*($target-$prev['densidad_seca_kg_m3'])/($x-$prev['densidad_seca_kg_m3']);break;
                    }$prev=$p;
                }
                if($cbrTarget===null){$repeat=true;$warnings[]='Densidad objetivo fuera del intervalo medido. Preparar probeta adicional.';}
            }
        }
        $warnings[]='Piloto: grupo AASHTO declarado, origen revisado manualmente, interpolación lineal local de CBR-densidad; pendiente revisión técnica y método 2025.';
        return ['resultados'=>['densidad_objetivo_kg_m3'=>$target,'cbr_objetivo'=>$repeat||$cbrTarget===null?null:round($cbrTarget,1,PHP_ROUND_HALF_UP)],
            'unidades'=>['densidad_objetivo_kg_m3'=>'kg/m³','cbr_objetivo'=>'%'],'probetas_cbr'=>$points,'avisos'=>$warnings,'requiere_repeticion'=>$repeat];
    }




    public static function externalReferenceSchema():array{
        $t=static fn($key,$label,$required=true,$max=180)=>['key'=>$key,'label'=>$label,'type'=>'text','required'=>$required,'max_length'=>$max];
        $n=static fn($key,$label,$required=false,$min=0,$max=4000)=>['key'=>$key,'label'=>$label,'type'=>'decimal','required'=>$required,'min'=>$min,'max'=>$max];
        $s=static fn($key,$label,$options)=>['key'=>$key,'label'=>$label,'type'=>'select','required'=>true,'options'=>$options];
        return [$n('material_id','ID material de obra',true,1,9007199254740991),
            $s('metodo','Método de referencia',['proctor','relativa']),
            $t('laboratorio','Laboratorio emisor'),$t('informe','Número del informe',true,80),$t('version_documento','Versión / revisión original',true,80),
            $t('fecha_informe','Fecha informe (AAAA-MM-DD)',true,10),$t('muestra','Identificación muestra externa'),
            $t('procedencia','Procedencia y descripción del material según informe',true,500),
            $t('norma_declarada','Método(s) y edición según informe'),$t('acreditacion_declarada','Acreditación / alcance declarado o no informado'),
            $t('documento','Referencia de archivo original y página(s)',true,500),$t('sha256_documento','SHA-256 del original (declarado, opcional)',false,64),
            $t('aplicabilidad','Justificación de correspondencia con material de obra',true,500),
            $s('unidad','Unidad original de densidad',['kg_m3','g_cm3']),
            $t('energia','Energía Proctor: normal / modificado (solo Proctor)',false,30),
            $n('dmcs','DMCS (solo Proctor)'),$n('ho_pct','Humedad óptima % (solo Proctor)',false,0,200),
            $n('dmin','Densidad mínima (solo relativa)'),$n('dmax','Densidad máxima (solo relativa)')];
    }
    public static function externalReferenceData(array $input):array{
        $schema=self::externalReferenceSchema();$c=self::fields($schema,$input);
        foreach($schema as $f)if($f['required']&&$f['type']==='text'&&trim($c[$f['key']])==='')throw new InvalidArgumentException('Completa '.$f['label']);
        if(floor($c['material_id'])!==$c['material_id'])throw new InvalidArgumentException('ID material entero requerido');
        $c['material_id']=(int)$c['material_id'];
        $d=\DateTimeImmutable::createFromFormat('!Y-m-d',$c['fecha_informe']);
        if(!$d||$d->format('Y-m-d')!==$c['fecha_informe'])throw new InvalidArgumentException('Fecha de informe inválida');
        if($c['sha256_documento']!==null&&!preg_match('/^[a-fA-F0-9]{64}$/D',$c['sha256_documento']))throw new InvalidArgumentException('SHA-256 declarado inválido');
        if($c['sha256_documento']!==null)$c['sha256_documento']=strtolower($c['sha256_documento']);
        $factor=$c['unidad']==='g_cm3'?1000:1;
        $density=static function(?float $v)use($factor):float{
            if($v===null||$v*$factor<=0||$v*$factor>4000)throw new InvalidArgumentException('Densidad inválida en unidad seleccionada');
            return $v*$factor;
        };
        if($c['metodo']==='proctor'){
            if(!in_array($c['energia'],['normal','modificado'],true)||$c['ho_pct']===null||$c['dmin']!==null||$c['dmax']!==null)throw new InvalidArgumentException('Proctor requiere energía, DMCS y humedad óptima; no mezclar extremos');
            $values=['dmcs_kg_m3'=>$density($c['dmcs']),'ho_pct'=>$c['ho_pct']];
        }else{
            if($c['energia']!==null||$c['dmcs']!==null||$c['ho_pct']!==null)throw new InvalidArgumentException('No mezclar datos Proctor y densidades extremas');
            $min=$density($c['dmin']);$max=$density($c['dmax']);if($min>=$max)throw new InvalidArgumentException('Máxima debe superar mínima');
            $values=['dmin_kg_m3'=>$min,'dmax_kg_m3'=>$max];
        }
        return ['alcance'=>'referencia_externa_piloto','origen'=>'externo','material_id'=>$c['material_id'],'metodo'=>$c['metodo'],'documento_original'=>$c,'valores'=>$values,'emision_oficial'=>false];
    }

    public static function fieldSchema():array {
        $n=static fn($key,$label,$unit='',$required=true,$min=0,$max=1000000)=>['key'=>$key,'label'=>$label,'type'=>'decimal','unit'=>$unit,'required'=>$required,'min'=>$min,'max'=>$max];
        $t=static fn($key,$label,$required=true,$max=180)=>['key'=>$key,'label'=>$label,'type'=>'text','required'=>$required,'max_length'=>$max];
        $s=static fn($key,$label,$options)=>['key'=>$key,'label'=>$label,'type'=>'select','options'=>$options,'required'=>true];
        $id=static fn($k,$l)=>$n($k,$l,'',false,1,9007199254740991);
        return ['comunes'=>[$id('ot_id','ID OT de prueba'),$id('material_id','ID material de obra'),
            $t('fecha','Fecha de ensayo (AAAA-MM-DD)',true,10),$t('estructura','Estructura común'),$t('capa','Capa común'),
            $t('sector','Sector/tramo común'),$t('ejecutor','Laboratorista'),$t('equipo','Identificación equipo'),
            $t('calibracion','Referencia de calibración/verificación'),
            $s('referencia','Referencia de compactación',['sin_referencia','proctor_revisado','relativa_revisada','proctor_externo','relativa_externa','proctor','relativa']),
            $id('referencia_revisada_id','ID referencia revisada común'),$t('aplicabilidad','Justificación de aplicabilidad de referencia revisada',false,500),
            $id('proctor_id','ID resultado Proctor'),$id('dmin_id','ID resultado densidad mínima'),$id('dmax_id','ID resultado densidad máxima')],
            'punto'=>[$t('codigo','Código del control',true,80),$t('ubicacion','Ubicación precisa (referencia física)'),
                $t('estructura','Estructura (si difiere)',false),$t('capa','Capa (si difiere)',false),
                $t('sector','Sector (si difiere)',false),$t('kilometraje','Kilometraje / progresiva',false,80),
                $t('lado','Eje / lado',false,80),$n('profundidad_cm','Profundidad','cm',true,0,1000),
                $n('espesor_cm','Espesor de capa','cm',false,0,1000),$t('hora','Hora (HH:MM)',false,5),
                $id('referencia_revisada_id','Referencia revisada distinta (opcional)'),$t('aplicabilidad','Justificación específica (si cambia referencia)',false,500),
                $id('proctor_id','Proctor distinto (opcional)'),$id('dmin_id','Mínima distinta (opcional)'),$id('dmax_id','Máxima distinta (opcional)'),
                $t('observaciones','Observaciones',false,500)],
            'S14'=>[$s('modo','Modo registrado por equipo',['transmision_directa','retrodispersion']),$n('duracion_s','Tiempo de lectura','s',true,1,3600),
                $n('dch','Densidad húmeda informada por equipo','kg/m³',true,1,4000),
                $s('base_humedad','Unidad de humedad informada',['porcentaje_masa_seca','kg_m3_agua']),
                $n('humedad','Humedad (valor según unidad seleccionada)','',true,0,4000),
                $n('dcs_equipo','Densidad seca informada por equipo','kg/m³',false,1,4000),
                $t('registro_equipo','Identificador de lectura / registro original'),
                $t('verificacion','Referencia de verificación del equipo y correcciones aplicadas')],
            'S15'=>[$s('cono','Cono utilizado',['convencional']),$s('sobretamano','Material sin sobretamaño que requiera corrección',['confirmado','no_confirmado']),
                $n('arena_inicial_g','Conjunto + arena inicial','g',true,1),$n('arena_final_g','Conjunto + arena final','g'),
                $n('arena_cono_g','Masa calibrada arena cono basal','g'),$n('densidad_arena_g_cm3','Densidad calibrada arena','g/cm³',true,.1,4),
                $n('suelo_humedo_g','Masa neta suelo húmedo extraído','g',true,1),
                $n('humeda_g','Recipiente + muestra húmeda','g'),$n('seca_g','Recipiente + muestra seca','g'),$n('tara_g','Tara recipiente','g'),
                $t('arena_lote','Lote arena y referencia de calibración'),$t('capsula','Identificación recipiente')]];
    }
    public static function fieldBatch(string $method,array $common,array $rows):array {
        $schema=self::fieldSchema();
        if(!in_array($method,['S14','S15'],true)||!array_is_list($rows)||count($rows)<1||count($rows)>60)
            throw new InvalidArgumentException('Método o cantidad de controles inválidos (1–60)');
        $c=self::fields($schema['comunes'],$common);
        foreach(['ot_id','material_id','proctor_id','dmin_id','dmax_id','referencia_revisada_id'] as $key)if($c[$key]!==null&&floor($c[$key])!==$c[$key])throw new InvalidArgumentException('ID entero requerido: '.$key);
        $date=\DateTimeImmutable::createFromFormat('!Y-m-d',$c['fecha']);
        if(!$date||$date->format('Y-m-d')!==$c['fecha'])throw new InvalidArgumentException('Fecha inválida');
        $reviewed=in_array($c['referencia'],['proctor_revisado','relativa_revisada','proctor_externo','relativa_externa'],true);
        if(!$reviewed&&($c['referencia_revisada_id']!==null||$c['aplicabilidad']!==null))throw new InvalidArgumentException('No mezclar referencias revisadas y directas');
        $out=[];$seen=[];
        foreach($rows as $i=>$row){
            if(!is_array($row)||!is_array($row['punto']??null)||!is_array($row['mediciones']??null))throw new InvalidArgumentException('Control inválido');
            $p=self::fields($schema['punto'],$row['punto']);$m=self::fields($schema[$method],$row['mediciones']);
            foreach(['proctor_id','dmin_id','dmax_id'] as $key){$p[$key]=$p[$key]??$c[$key];if($p[$key]!==null&&floor($p[$key])!==$p[$key])throw new InvalidArgumentException('ID entero requerido');}
            foreach(['estructura','capa','sector'] as $key)$p[$key]=$p[$key]??$c[$key];
            foreach(['codigo','ubicacion','estructura','capa','sector'] as $key)if(trim($p[$key])==='')throw new InvalidArgumentException('Completa '.$key);
            $key=mb_strtolower($p['codigo']);if(isset($seen[$key]))throw new InvalidArgumentException('Código de control repetido');$seen[$key]=true;
            if($p['hora']!==null&&!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D',$p['hora']))throw new InvalidArgumentException('Hora inválida');
            $ref=$c['referencia'];
            if($reviewed){
                $override=$p['referencia_revisada_id'];$p['referencia_revisada_id']=$override??$c['referencia_revisada_id'];
                if($p['referencia_revisada_id']===null||floor($p['referencia_revisada_id'])!==$p['referencia_revisada_id']||$p['proctor_id']!==null||$p['dmin_id']!==null||$p['dmax_id']!==null)throw new InvalidArgumentException('Selecciona referencia revisada sin IDs directos');
                if($override!==null&&$override!==$c['referencia_revisada_id']&&trim((string)$p['aplicabilidad'])==='')throw new InvalidArgumentException('Justifica referencia diferente por control');
                $p['aplicabilidad']=$p['aplicabilidad']??$c['aplicabilidad'];
                if(trim((string)$p['aplicabilidad'])==='')throw new InvalidArgumentException('Justifica aplicabilidad de referencia al punto');
            }else{
                if($p['referencia_revisada_id']!==null||$p['aplicabilidad']!==null)throw new InvalidArgumentException('No mezclar referencias revisadas y directas');
                unset($p['referencia_revisada_id'],$p['aplicabilidad']);
            }
            if(($ref==='sin_referencia'&&($p['proctor_id']!==null||$p['dmin_id']!==null||$p['dmax_id']!==null))||
               ($ref==='proctor'&&($p['proctor_id']===null||$p['dmin_id']!==null||$p['dmax_id']!==null))||
               ($ref==='relativa'&&($p['proctor_id']!==null||$p['dmin_id']===null||$p['dmax_id']===null)))
                throw new InvalidArgumentException('Referencias incompatibles con método seleccionado');
            $r=[];$warnings=[];
            if($method==='S14'){
                $wet=$m['dch'];
                if($m['base_humedad']==='kg_m3_agua'){
                    $dry=$wet-$m['humedad'];if($dry<=0)throw new InvalidArgumentException('Masa de agua volumétrica supera densidad húmeda');
                    $w=100*$m['humedad']/$dry;
                }else{$w=$m['humedad'];$dry=$wet/(1+$w/100);}
                if($m['dcs_equipo']!==null&&abs($m['dcs_equipo']-$dry)>0.00001)$warnings[]='Densidad seca informada por equipo difiere del cálculo; revisar unidades, redondeo y correcciones.';
                $warnings[]='Lecturas instrumentales declaradas: verificar registro original y correcciones. No calibra ni opera el equipo.';
            }else{
                if($m['sobretamano']!=='confirmado')throw new InvalidArgumentException('Piloto cono convencional sin corrección por sobretamaño');
                $sand=$m['arena_inicial_g']-$m['arena_final_g']-$m['arena_cono_g'];
                $dryNet=$m['seca_g']-$m['tara_g'];$water=$m['humeda_g']-$m['seca_g'];
                if($sand<=0||$dryNet<=0||$water<0||$m['humeda_g']-$m['tara_g']>$m['suelo_humedo_g'])throw new InvalidArgumentException('Masas incoherentes de arena o humedad');
                $vol=$sand/$m['densidad_arena_g_cm3'];$w=100*$water/$dryNet;
                $wet=1000*$m['suelo_humedo_g']/$vol;$dry=$wet/(1+$w/100);
                $r=['arena_perforacion_g'=>$sand,'volumen_perforacion_cm3'=>$vol];
            }
            if(!is_finite($dry)||!is_finite($w)||$w>200||$dry<=0||$wet>4000)throw new InvalidArgumentException('Densidad o humedad fuera del alcance piloto; revisar unidades');
            $r+=['dch_kg_m3'=>$wet,'humedad_pct'=>$w,'dcs_kg_m3'=>$dry,'compactacion_pct'=>null,'densidad_relativa_pct'=>null];
            $out[]=['version_payload'=>2,'definicion_id'=>$method.'-campo-piloto-v1','version_esquema'=>1,'version_algoritmo'=>1,'norma'=>null,
                'referencia_consultada'=>$method==='S14'?'MC-V8 8.502.1/8.502.2 (referencia histórica; edición aplicable pendiente)':'MC-V8 8.102.9 histórico, cono convencional sin sobretamaño',
                'alcance'=>'piloto_no_validado','contexto'=>['comunes'=>$reviewed?$c:array_diff_key($c,array_flip(['referencia_revisada_id','aplicabilidad'])),'punto'=>$p],'mediciones'=>$m,'resultados'=>$r,'avisos'=>$warnings];
        }
        return $out;
    }


    public static function explorationSchema():array {
        $t=static fn($k,$l,$req=true,$max=180)=>['key'=>$k,'label'=>$l,'type'=>'text','required'=>$req,'max_length'=>$max];
        $n=static fn($k,$l,$u='m',$req=true,$min=0,$max=100)=>['key'=>$k,'label'=>$l,'type'=>'decimal','unit'=>$u,'required'=>$req,'min'=>$min,'max'=>$max];
        $s=static fn($k,$l,$options)=>['key'=>$k,'label'=>$l,'type'=>'select','options'=>$options,'required'=>true];
        return ['campos'=>[
            $n('ot_id','ID OT de prueba','',false,1,9007199254740991),$t('codigo','Código de calicata',true,80),
            $t('fecha','Fecha de exploración',true,10),$t('ubicacion','Ubicación física'),$t('sector','Sector / tramo'),
            $t('progresiva','Kilometraje / progresiva',false,80),$t('plano','Identificación de plano / croquis',false),
            $t('latitud','Latitud WGS84 (opcional)',false,24),$t('longitud','Longitud WGS84 (opcional)',false,24),
            $t('cota','Cota y sistema de referencia (si se conoce)',false),$n('profundidad_m','Profundidad explorada','m',true,.01,100),
            $n('largo_m','Largo','m',false,.01,100),$n('ancho_m','Ancho','m',false,.01,100),
            $t('ejecutor','Ejecutor / descriptor'),$t('responsable','Responsable técnico declarado'),
            $t('motivo_termino','Motivo de término de exploración'),$t('fotos','Identificadores de fotos (sin adjuntar archivos)',false,500),
            $t('observaciones','Observaciones',false,500)
        ],'tablas'=>[
            ['key'=>'estratos','label'=>'Estratos observados (desde superficie hacia abajo)','min_rows'=>1,'max_rows'=>40,'campos'=>[
                $t('codigo','Código de estrato',true,80),$n('desde_m','Desde'),$n('hasta_m','Hasta'),$t('descripcion','Descripción visual',true,500),
                $t('color','Color observado'),$s('humedad','Condición de humedad',['seco','humedo','mojado','saturado','no_determinado']),
                $t('consistencia','Consistencia / compacidad visual',false),$t('estructura','Estructura del suelo',false),
                $t('clasificacion_visual','Símbolo visual-manual provisional (si se conoce)',false,80),
                $t('inclusiones','Raíces, gravas, inclusiones u otros',false,500),$t('foto','Identificador de foto',false)
            ]],
            ['key'=>'muestras','label'=>'Muestras obtenidas (opcional; vincular ID existente si disponible)','min_rows'=>0,'max_rows'=>60,'campos'=>[
                $t('codigo','Código de muestra',true,80),$t('estrato','Código de estrato',true,80),$n('desde_m','Desde'),$n('hasta_m','Hasta'),
                $s('tipo','Tipo de muestra',['alterada','inalterada','otra']),$t('recipiente','Identificación de envase / conservación',false),
                $n('muestra_id','ID muestra ya registrada en laboratorio','',false,1,9007199254740991),$t('observaciones','Observaciones',false,500)
            ]],
            ['key'=>'napa','label'=>'Observaciones de napa freática','min_rows'=>1,'max_rows'=>30,'campos'=>[
                $t('fecha','Fecha de observación',true,10),$t('hora','Hora (HH:MM)',false,5),
                $s('estado','Estado',['observada','no_observada_hasta_fondo','no_evaluada']),
                $n('profundidad_m','Profundidad observada (solo si observada)','m',false),
                $t('observaciones','Condiciones / motivo si no evaluada',false,500)
            ]]
        ]];
    }
    public static function exploration(array $input):array {
        if(array_diff(array_keys($input),['campos','tablas'])||!is_array($input['campos']??null)||!is_array($input['tablas']??null))
            throw new InvalidArgumentException('Estructura de exploración inválida');
        $s=self::explorationSchema();$c=self::fields($s['campos'],$input['campos']);$tables=$input['tablas'];
        if(array_diff(array_keys($tables),array_column($s['tablas'],'key')))throw new InvalidArgumentException('Tabla desconocida');
        $validateDate=static function(string $d):void{
            $p=\DateTimeImmutable::createFromFormat('!Y-m-d',$d);
            if(!$p||$p->format('Y-m-d')!==$d)throw new InvalidArgumentException('Fecha inválida');
        };
        $validateDate($c['fecha']);
        if($c['ot_id']!==null&&floor($c['ot_id'])!==$c['ot_id'])throw new InvalidArgumentException('OT debe ser un entero');
        if(($c['latitud']===null)!==($c['longitud']===null))throw new InvalidArgumentException('Completa ambas coordenadas o ninguna');
        foreach(['latitud'=>90,'longitud'=>180] as $k=>$bound){
            if($c[$k]!==null){
                $v=str_replace(',','.',$c[$k]);
                if(!preg_match('/^-?\d+(?:\.\d+)?$/D',$v)||abs((float)$v)>$bound)throw new InvalidArgumentException('Coordenada inválida: '.$k);
                $c[$k]=(float)$v;
            }
        }
        $data=[];
        foreach($s['tablas'] as $t){
            $rows=$tables[$t['key']]??null;
            if(!is_array($rows)||!array_is_list($rows)||count($rows)<$t['min_rows']||count($rows)>$t['max_rows'])throw new InvalidArgumentException('Cantidad inválida de '.$t['key']);
            $data[$t['key']]=[];
            foreach($rows as $row){if(!is_array($row))throw new InvalidArgumentException('Fila inválida');$data[$t['key']][]=self::fields($t['campos'],$row);}
        }
        $indexed=[];$bottom=0.0;$profile=[];
        foreach($data['estratos'] as $r){
            $key=mb_strtolower($r['codigo']);if($key===''||isset($indexed[$key]))throw new InvalidArgumentException('Código de estrato repetido o vacío');
            if(abs($r['desde_m']-$bottom)>1e-8||$r['hasta_m']<=$r['desde_m']||$r['hasta_m']>$c['profundidad_m']+1e-8)
                throw new InvalidArgumentException('Estratos deben cubrir la profundidad sin huecos ni solapamientos; revisar '.$r['codigo']);
            if(trim($r['descripcion'])===''||trim($r['color'])==='')throw new InvalidArgumentException('Descripción y color requeridos');
            $indexed[$key]=$r;$bottom=$r['hasta_m'];
            $profile[]=$r+['espesor_m'=>$r['hasta_m']-$r['desde_m']];
        }
        if(abs($bottom-$c['profundidad_m'])>1e-8)throw new InvalidArgumentException('Último estrato debe terminar en profundidad explorada');
        $codes=[];$ids=[];
        foreach($data['muestras'] as &$m){
            $key=mb_strtolower($m['codigo']);$layer=$indexed[mb_strtolower($m['estrato'])]??null;
            if($key===''||isset($codes[$key])||!$layer||$m['desde_m']<$layer['desde_m']||$m['hasta_m']>$layer['hasta_m']||$m['hasta_m']<$m['desde_m'])throw new InvalidArgumentException('Muestra repetida o fuera de su estrato: '.$m['codigo']);
            $codes[$key]=true;$m['estrato']=$layer['codigo'];
            if($m['muestra_id']!==null){$id=$m['muestra_id'];if(floor($id)!==$id||isset($ids[(string)$id]))throw new InvalidArgumentException('ID muestra inválido o duplicado');$ids[(string)$id]=true;}
        }unset($m);
        foreach($data['napa'] as $r){
            $validateDate($r['fecha']);if($r['fecha']<$c['fecha'])throw new InvalidArgumentException('Observación de napa anterior a exploración');
            if($r['hora']!==null&&!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D',$r['hora']))throw new InvalidArgumentException('Hora de napa inválida');
            if($r['estado']==='observada'&&($r['profundidad_m']===null||$r['profundidad_m']>$c['profundidad_m']))throw new InvalidArgumentException('Profundidad de napa fuera de calicata');
            if($r['estado']!=='observada'&&$r['profundidad_m']!==null)throw new InvalidArgumentException('No asignar profundidad a napa no observada/no evaluada');
            if($r['estado']==='no_evaluada'&&trim((string)$r['observaciones'])==='')throw new InvalidArgumentException('Indica motivo por el que no se evaluó la napa');
        }
        foreach(['codigo','ubicacion','sector','ejecutor','responsable','motivo_termino'] as $key)if(trim($c[$key])==='')throw new InvalidArgumentException('Completa '.$key);
        return ['version_payload'=>2,'definicion_id'=>'S16-calicata-piloto-v1','version_esquema'=>1,'version_algoritmo'=>1,'norma'=>null,
            'referencia_consultada'=>'NCh1508:2014, secciones 6.2, 6.3, 6.4 y anexo A; registro de campo, no informe geotécnico completo',
            'alcance'=>'piloto_no_validado','mediciones'=>['campos'=>$c,'tablas'=>$data],'perfil'=>$profile,
            'avisos'=>['Clasificación visual declarada, no equivale a clasificación de laboratorio. No determina recomendaciones de fundación.',
                'Las fotografías se identifican por referencia; archivos y plano digital pendientes.',
                'No observar napa hasta el fondo no demuestra ausencia de agua a mayor profundidad o en otra fecha.']];
    }



    public static function complementSchema():array {
        $n=static fn($k,$l,$u='',$req=true,$min=0,$max=1000000)=>['key'=>$k,'label'=>$l,'type'=>'decimal','unit'=>$u,'required'=>$req,'min'=>$min,'max'=>$max];
        $t=static fn($k,$l,$req=true,$max=180)=>['key'=>$k,'label'=>$l,'type'=>'text','required'=>$req,'max_length'=>$max];
        $s=static fn($k,$l,$opts)=>['key'=>$k,'label'=>$l,'type'=>'select','options'=>$opts,'required'=>true];
        $common=[$n('ot_id','ID OT','',false,1,9007199254740991),$n('material_id','ID material','',false,1,9007199254740991),
            $t('codigo','Código control',true,80),$t('fecha','Fecha AAAA-MM-DD',true,10),$t('ubicacion','Ubicación'),$t('sector','Sector / tramo'),$t('estructura','Estructura'),$t('capa','Capa / horizonte'),
            $t('kilometraje','Kilometraje',false),$t('lado','Lado / eje',false),$n('profundidad_cm','Profundidad inicial','cm'),$t('ejecutor','Ejecutor'),$t('equipo','Equipo utilizado'),
            $t('calibracion','Referencia calibración / verificación'),$t('procedimiento','Método y versión declarados'),$t('observaciones','Observaciones',false,500)];
        $def=static fn($fields,$rows,$label,$min,$max)=>['campos'=>array_merge($common,$fields),'tablas'=>[['key'=>'lecturas','label'=>$label,'min_rows'=>$min,'max_rows'=>$max,'campos'=>$rows]]];
        return [
            'S18'=>$def([$n('masa_kg','Masa martillo','kg',true,.01,100),$n('caida_mm','Altura caída','mm',true,1,2000),$n('cono_mm','Diámetro cono','mm',true,1,100),$n('angulo','Ángulo cono','°',true,1,180),$s('sentido','Lectura aumenta con penetración',['creciente','decreciente']),$t('termino','Motivo término (incluye rechazo si ocurrió)')],
                [$n('golpes','Golpes acumulados','',true,0,100000),$n('lectura_mm','Lectura original','mm',true,0,10000)],'Lecturas de cono dinámico (comenzar con 0 golpes)',2,200),
            'S36'=>$def([$t('tipo','Tipo y modelo de penetrómetro'),$t('unidad','Unidad indicada por el instrumento',true,40),$t('escala','Escala / rango'),$t('condicion','Condición del suelo y superficie')],
                [$t('punto','Identificación lectura',true,80),$n('profundidad_cm','Profundidad','cm'),$n('lectura','Lectura instrumental'),$t('nota','Observación',false)],'Lecturas declaradas del penetrómetro',1,100),
            'S37'=>$def([$s('tipo','Tipo de medición',['testigo_asfaltico','capa_en_terreno','otro']),$t('muestra','Identificación testigo o punto'),$s('estado','Condición de medición',['apta_declarada','deteriorada','no_evaluada']),$t('criterio','Especificación de espesor / referencia',false)],
                [$t('capa','Identificación capa',true,80),$n('m1_mm','Medición 1','mm',true,.01,10000),$n('m2_mm','Medición 2','mm',true,.01,10000),$n('m3_mm','Medición 3','mm',true,.01,10000),$n('m4_mm','Medición 4','mm',true,.01,10000),$n('nominal_mm','Espesor nominal (opcional)','mm',false,.01,10000)],'Cuatro mediciones por capa (testigo: posiciones a 90°)',1,40),
            'S38'=>$def([$t('filtro','Identificación material filtro'),$t('protegido','Identificación suelo/material protegido'),$t('fuentes','Informes y versiones de antecedentes'),$t('criterio','Documento, cláusula y criterio aplicable')],
                [$t('parametro','Parámetro / relación evaluada'),$n('valor','Valor medido o informado','',false),$t('unidad','Unidad',false,40),$t('limite','Límite o condición textual'),$t('fuente','Fuente de lectura'),$s('estado','Observación declarada',['pendiente','satisface_declarado','no_satisface_declarado','no_aplica']),$t('nota','Justificación / observación',false,500)],'Criterios declarados de filtro; sin conformidad automática',1,60)
        ];
    }
    public static function complementResult(string $code,array $input):array{
        $schema=self::complementSchema()[$code]??null;
        if(!$schema||!is_array($input['campos']??null)||!is_array($input['tablas']??null)||array_diff(array_keys($input),['campos','tablas'])||array_diff(array_keys($input['tablas']),['lecturas']))throw new InvalidArgumentException('Entrada de control inválida');
        $c=self::fields($schema['campos'],$input['campos']);$rows=$input['tablas']['lecturas']??null;$def=$schema['tablas'][0];
        if(!is_array($rows)||!array_is_list($rows)||count($rows)<$def['min_rows']||count($rows)>$def['max_rows'])throw new InvalidArgumentException('Cantidad de lecturas inválida');
        foreach($schema['campos'] as $field)if($field['required']&&$field['type']==='text'&&trim($c[$field['key']])==='')throw new InvalidArgumentException('Completa '.$field['label']);
        $date=\DateTimeImmutable::createFromFormat('!Y-m-d',$c['fecha']);if(!$date||$date->format('Y-m-d')!==$c['fecha'])throw new InvalidArgumentException('Fecha inválida');
        foreach(['ot_id','material_id'] as $k)if($c[$k]!==null&&floor($c[$k])!==$c[$k])throw new InvalidArgumentException('ID entero requerido');
        $raw=[];foreach($rows as $r){if(!is_array($r))throw new InvalidArgumentException('Lectura inválida');$v=self::fields($def['campos'],$r);foreach($def['campos'] as $field)if($field['required']&&$field['type']==='text'&&trim($v[$field['key']])==='')throw new InvalidArgumentException('Completa '.$field['label']);$raw[]=$v;}
        $series=[];$result=[];$warnings=['Piloto no validado. No emite conformidad ni recomendación de diseño.'];
        if($code==='S18'){
            $first=$raw[0]['lectura_mm'];$previous=null;$zero=false;$sign=$c['sentido']==='creciente'?1:-1;
            foreach($raw as $i=>$r){
                $g=$r['golpes'];$z=$sign*($r['lectura_mm']-$first);
                if(floor($g)!==$g||($i===0&&$g!==0.0)||$z<0)throw new InvalidArgumentException('Golpes enteros y primera lectura con cero golpes');
                $dn=null;
                if($previous!==null){
                    $dg=$g-$previous['golpes'];$dz=$z-$previous['penetracion_mm'];
                    if($dg<=0||$dz<0)throw new InvalidArgumentException('Golpes crecientes y penetración no decreciente');
                    $dn=$dz/$dg;if($dn===0.0)$zero=true;
                }
                $series[]=$previous=$r+['penetracion_mm'=>$z,'indice_mm_golpe'=>$dn];
            }
            $result=['penetracion_total_mm'=>$previous['penetracion_mm'],'golpes_totales'=>$previous['golpes'],'indice_global_mm_golpe'=>$previous['penetracion_mm']/$previous['golpes']];
            if($zero)$warnings[]='Intervalos sin avance: revisar rechazo; no interpretar índice cero como soporte infinito.';
            $warnings[]='Índices descriptivos por intervalo; no identifica estratos automáticamente ni estima CBR. Contrastar equipo y versión MOP 8.102.12.';
        }elseif($code==='S37'){
            $seen=[];$total=0.0;
            foreach($raw as $r){
                $key=mb_strtolower($r['capa']);if(isset($seen[$key]))throw new InvalidArgumentException('Capa repetida');$seen[$key]=true;
                $avg=array_sum([$r['m1_mm'],$r['m2_mm'],$r['m3_mm'],$r['m4_mm']])/4;
                $valid=$c['estado']==='apta_declarada';$total+=$avg;
                $series[]=$r+['promedio_mm'=>$valid?$avg:null,'diferencia_nominal_mm'=>$valid&&$r['nominal_mm']!==null?$avg-$r['nominal_mm']:null];
            }
            $result=['capas_registradas'=>count($series),'suma_promedios_mm'=>$c['estado']==='apta_declarada'?$total:null];
            $warnings[]='Promedios descriptivos, no decisión de aceptación. Verificar MC 8.302.41 edición aplicable si es testigo asfáltico; otros tipos requieren procedimiento propio.';
        }elseif($code==='S36'){
            $series=$raw;$result=['lecturas_registradas'=>count($raw)];
            $warnings[]='Tipo de penetrómetro por confirmar. No convierte lectura en resistencia ni promedia magnitudes sin verificar método y unidad.';
        }else{
            foreach($raw as $r)if(in_array($r['estado'],['satisface_declarado','no_satisface_declarado'],true)&&trim((string)$r['nota'])==='')throw new InvalidArgumentException('Justifica evaluación declarada');
            $series=$raw;$result=['criterios_registrados'=>count($raw),'evaluacion_automatica'=>null];
            $warnings[]='Criterio y resultados declarados por operador; no se verifica granulometría, no se calcula cumplimiento y método del laboratorio pendiente.';
        }
        return ['version_payload'=>2,'definicion_id'=>$code.'-complementario-piloto-v1','version_esquema'=>1,'version_algoritmo'=>1,'norma'=>null,'alcance'=>'piloto_no_validado',
            'referencia_consultada'=>$code==='S18'?'MC-V8 8.102.12 histórico':($code==='S37'?'MC-V8 8.302.41 histórico solo testigo asfáltico':'Procedimiento específico pendiente'),
            'contexto'=>['comunes'=>['ot_id'=>$c['ot_id'],'material_id'=>$c['material_id'],'fecha'=>$c['fecha'],'referencia'=>'sin_referencia'],'punto'=>['codigo'=>$c['codigo'],'ubicacion'=>$c['ubicacion'],'sector'=>$c['sector'],'estructura'=>$c['estructura'],'capa'=>$c['capa'],'profundidad_cm'=>$c['profundidad_cm']]],
            'mediciones'=>['campos'=>$c,'tablas'=>['lecturas'=>$raw]],'resultados'=>$result,'serie'=>$series,'avisos'=>$warnings];
    }

    public static function waterSchema():array {
        $n=static fn($k,$l,$u='',$req=true,$min=0,$max=1000000)=>['key'=>$k,'label'=>$l,'type'=>'decimal','unit'=>$u,'required'=>$req,'min'=>$min,'max'=>$max];
        $t=static fn($k,$l,$req=true,$max=180)=>['key'=>$k,'label'=>$l,'type'=>'text','required'=>$req,'max_length'=>$max];
        $s=static fn($k,$l,$opts)=>['key'=>$k,'label'=>$l,'type'=>'select','options'=>$opts,'required'=>true];
        $common=[$n('ot_id','ID OT','',false,1,9007199254740991),$n('material_id','ID material','',false,1,9007199254740991),$t('codigo','Código control',true,80),$t('fecha','Fecha AAAA-MM-DD',true,10),$t('ubicacion','Ubicación'),$t('sector','Sector'),$t('horizonte','Horizonte / estrato'),$n('profundidad_cm','Profundidad','cm'),$t('utm','Coordenadas UTM, huso y datum'),$t('calicata','Calicata/estrato de referencia (opcional)',false),$s('napa','Napa e influencia',['no_detectada','detectada','no_evaluada']),$t('ejecutor','Ejecutor'),$t('equipo','Instrumentos'),$t('observaciones','Observaciones',false,500)];
        $p=array_merge($common,[$n('tmax_mm','Tamaño máximo partícula','mm',true,0,1016)]);
        foreach(['diam_sup_1','diam_sup_2','diam_inf_1','diam_inf_2','alto_1','alto_2','alto_3','alto_centro'] as $k)$p[]=$n($k,str_replace('_',' ',$k),'mm',true,1,5000);
        $p=array_merge($p,[$n('saturacion_h','Saturación por tiempo','h'),$n('nivel_saturacion_mm','Altura mínima mantenida','mm'),$s('estado','Estado',['medido','sin_lectura_lento','sin_lectura_rapido','incompleto']),$t('motivo','Evidencia/motivo si no medido',false,500)]);
        $a=array_merge($common,[$n('largo_mm','Largo','mm',true,1),$n('ancho_mm','Ancho','mm',true,1),$n('alto_mm','Profundidad cavidad','mm',true,1),$t('preparacion','Preparación y acondicionamiento'),$n('indice_pozo','Índice pozo declarado','L/m²/día',false),$n('indice_dren','Índice dren declarado','L/m²/día',false),$t('fuente_curva','Fuente de curva, documento y página',false,500)]);
        return self::complementSchema()+['S17'=>['campos'=>$p,'tablas'=>[['key'=>'lecturas','label'=>'Lecturas Porchet','min_rows'=>0,'max_rows'=>100,'campos'=>[$n('tiempo_s','Tiempo acumulado','s',true,0,7200),$n('altura_mm','Nivel desde fondo','mm',true,0,5000)]]]],'S35'=>['campos'=>$a,'tablas'=>[['key'=>'lecturas','label'=>'Descenso de 25 mm por repetición','min_rows'=>1,'max_rows'=>60,'campos'=>[$n('inicio_mm','Nivel inicial','mm'),$n('fin_mm','Nivel final','mm'),$n('tiempo_s','Tiempo transcurrido','s',true,.001,86400)]]]]];
    }
    public static function waterResult(string $code,array $input):array {
        if(isset(self::complementSchema()[$code]))return self::complementResult($code,$input);
        $schema=self::waterSchema()[$code]??null;
        if(!$schema||!is_array($input['campos']??null)||!is_array($input['tablas']??null)||array_diff(array_keys($input),['campos','tablas'])||array_diff(array_keys($input['tablas']),['lecturas']))throw new InvalidArgumentException('Entrada hidráulica inválida');
        $c=self::fields($schema['campos'],$input['campos']);$rows=$input['tablas']['lecturas']??null;$def=$schema['tablas'][0];
        if(!is_array($rows)||!array_is_list($rows)||count($rows)<$def['min_rows']||count($rows)>$def['max_rows'])throw new InvalidArgumentException('Cantidad de lecturas inválida');
        foreach(['codigo','ubicacion','sector','horizonte','utm','ejecutor','equipo'] as $k)if(trim($c[$k])==='')throw new InvalidArgumentException('Completa '.$k);
        $date=\DateTimeImmutable::createFromFormat('!Y-m-d',$c['fecha']);if(!$date||$date->format('Y-m-d')!==$c['fecha'])throw new InvalidArgumentException('Fecha inválida');
        foreach(['ot_id','material_id'] as $k)if($c[$k]!==null&&floor($c[$k])!==$c[$k])throw new InvalidArgumentException('ID entero requerido');
        $readings=[];foreach($rows as $r){if(!is_array($r))throw new InvalidArgumentException('Lectura inválida');$readings[]=self::fields($def['campos'],$r);}
        $warnings=[];$result=[];$series=[];
        if($code==='S17'){
            $ds=[];$hs=[];foreach(['diam_sup_1','diam_sup_2','diam_inf_1','diam_inf_2'] as $k)$ds[]=$c[$k];foreach(['alto_1','alto_2','alto_3','alto_centro'] as $k)$hs[]=$c[$k];
            $d=array_sum($ds)/4;$H=array_sum($hs)/4;$tm=$c['tmax_mm'];
            $minD=$tm<318?600:($tm<457?750:($tm<635?1200:1800));$minH=$tm<457?600:1.3*$tm;
            $geometry=$d>=$minD&&$H>=$minH;
            foreach([[$ds,$d],[$hs,$H]] as [$values,$mean])foreach($values as $value)if(abs($value-$mean)/$mean>0.05+1e-12)$geometry=false;
            $sat=$c['saturacion_h']>=3&&$c['nivel_saturacion_mm']>=.9*$minH&&$c['nivel_saturacion_mm']<=min($hs);
            if(!$geometry)$warnings[]='Dimensiones insuficientes o variación superior al 5%.';
            if(!$sat)$warnings[]='Saturación por tiempo insuficiente.';
            if($c['napa']!=='no_detectada')$warnings[]='Influencia de napa pendiente de evaluación.';
            $prev=null;$rates=[];$stepOK=true;
            foreach($readings as $i=>$r){
                if($r['altura_mm']>min($hs))throw new InvalidArgumentException('Nivel de agua supera cavidad');
                if($i===0&&$r['tiempo_s']!==0.0)throw new InvalidArgumentException('Primera lectura en t=0');
                $k=null;if($prev!==null){
                    $dt=$r['tiempo_s']-$prev['tiempo_s'];$dh=$prev['altura_mm']-$r['altura_mm'];
                    if($dt<=0||$dh<0)throw new InvalidArgumentException('Tiempo creciente y nivel no ascendente requeridos');
                    if(abs($dh-10)>1e-8&&abs($dh-20)>1e-8)$stepOK=false;
                    $k=3600*$d/(4*$dt)*log((4*$prev['altura_mm']+$d)/(4*$r['altura_mm']+$d));$rates[]=$k;
                }
                $series[]=$r+['kfs_mm_h'=>$k];$prev=$r;
            }
            $drop=count($readings)>1?$readings[0]['altura_mm']-$prev['altura_mm']:0;
            $initial=count($readings)>0&&$readings[0]['altura_mm']>=$minH-150&&$readings[0]['altura_mm']<=$minH-50;
            $complete=count($rates)>0&&($drop>=100||$prev['tiempo_s']>=7200);
            if($c['estado']!=='medido'&&trim((string)$c['motivo'])==='')throw new InvalidArgumentException('Registra motivo y evidencia del estado');
            if(!$stepOK||!$initial||!$complete)$warnings[]='Serie fuera del perfil de lecturas piloto; revisar nivel inicial, intervalos y término.';
            $ok=$c['estado']==='medido'&&$geometry&&$sat&&$c['napa']==='no_detectada'&&$stepOK&&$initial&&$complete&&$drop>0;
            $result=['diametro_medio_mm'=>$d,'altura_media_mm'=>$H,'descenso_total_mm'=>$drop,'kfs_mm_h'=>$ok?array_sum($rates)/count($rates):null];
            $warnings[]='Estimación piloto, saturación por tiempo. Estados sin lectura declarados; validar evidencias, término y método autorizado.';
        }else{
            $nominal=$c['largo_mm']===300.0&&$c['ancho_mm']===300.0&&$c['alto_mm']===300.0;$times=[];
            foreach($readings as $r){if($r['inicio_mm']>$c['alto_mm']||$r['fin_mm']>=$r['inicio_mm'])throw new InvalidArgumentException('Alturas incoherentes');
                if(abs($r['inicio_mm']-150)>1e-8||abs($r['inicio_mm']-$r['fin_mm']-25)>1e-8)$nominal=false;
                $times[]=$r['tiempo_s'];$series[]=$r+['tiempo_min'=>$r['tiempo_s']/60];}
            if(($c['indice_pozo']!==null||$c['indice_dren']!==null)&&trim((string)$c['fuente_curva'])==='')throw new InvalidArgumentException('Identifica fuente de curva sanitaria');
            if(!$nominal)$warnings[]='Geometría o descenso fuera del perfil piloto; no calcular promedio para curva.';
            if($c['napa']!=='no_detectada')$warnings[]='Revisar influencia de napa.';
            $result=['tiempo_medio_min'=>$nominal?array_sum($times)/count($times)/60:null,'indice_pozo_declarado_l_m2_dia'=>$c['indice_pozo'],'indice_dren_declarado_l_m2_dia'=>$c['indice_dren']];
            $warnings[]='Índices declarados por lectura de curva; no se convierten automáticamente ni se dimensiona drenaje.';
        }
        return ['version_payload'=>2,'definicion_id'=>$code.'-hidraulica-piloto-v1','version_esquema'=>1,'version_algoritmo'=>1,'norma'=>null,'alcance'=>'piloto_no_validado','referencia_consultada'=>$code==='S17'?'NCh3610:2020 método B, sección 7 (copia no oficial)':'DS 236/1926, guía sanitaria; curva pendiente cotejo',
            'contexto'=>['comunes'=>['ot_id'=>$c['ot_id'],'material_id'=>$c['material_id'],'fecha'=>$c['fecha'],'referencia'=>'sin_referencia'],'punto'=>['codigo'=>$c['codigo'],'ubicacion'=>$c['ubicacion'],'sector'=>$c['sector'],'horizonte'=>$c['horizonte'],'profundidad_cm'=>$c['profundidad_cm']]],
            'mediciones'=>['campos'=>$c,'tablas'=>['lecturas'=>$readings]],'resultados'=>$result,'serie'=>$series,'avisos'=>$warnings];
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
        if($id===self::CBR){return ['version_payload'=>2,'definicion_id'=>$id,'version_esquema'=>1,'version_algoritmo'=>1,'norma'=>null,'referencia_consultada'=>$d['referencia_consultada'],'mediciones'=>$data,'alcance'=>'piloto_no_validado']+self::cbrResults($data);}
        if(in_array($id,[self::PN,self::PM,self::DMIN,self::DMAX],true)){
            return ['version_payload'=>2,'definicion_id'=>$id,'version_esquema'=>1,'version_algoritmo'=>1,'norma'=>null,
                'referencia_consultada'=>$d['referencia_consultada'],'mediciones'=>$data,'alcance'=>'piloto_no_validado']+self::densityResults($id,$data);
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
