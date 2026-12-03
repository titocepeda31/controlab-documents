<?php
declare(strict_types=1);
namespace Demo\Core;

use InvalidArgumentException;
use RuntimeException;

/** Small, dependency-free PDF 1.4 writer for server-generated pilot reports only.
 * No arbitrary HTML, user fonts, remote images, filesystem or embedded scripts.
 * Base-14 Courier/WinAnsi, rejects unsupported characters rather than dropping them.
 */
final class PilotReportPdf {
    private const M=28;
    private array $pages=[];
    private float $w=595.28,$h=841.89,$y=0;
    private array $header=[];
    private string $section='',$title='',$generated='';
    private int $index=-1;
    private array $densityHeader=[],$densityWidths=[];

    public static function render(array $report):string {
        if(($report['emision_oficial']??null)!==false||empty($report['paginas'])||count($report['paginas'])>500)throw new InvalidArgumentException('Informe piloto inválido o demasiado extenso');
        if(!function_exists('iconv'))throw new RuntimeException('PDF requiere extensión iconv',409);
        $p=new self();$p->title=$report['tipo_informe']['nombre']??'Composición libre de ensayos';
        if(isset($report['archivo_piloto']))$p->title.=' | '.$report['archivo_piloto']['numero'].' v'.$report['archivo_piloto']['version'];
        $p->generated=$report['generado_utc'];
        foreach($report['paginas'] as $page)$p->section($page);
        return $p->finish();
    }
    private static function value(mixed $v):string {
        if($v===null||$v==='')return '—';
        if(is_bool($v))return $v?'Sí':'No';
        if(is_int($v)||is_float($v)){if(!is_finite((float)$v))throw new InvalidArgumentException('Valor no finito');return str_replace('.',',',(string)$v);}
        if(is_string($v))return $v;
        return json_encode($v,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
    }
    private static function enc(string $s):string {
        $s=str_replace(["\r","\t"],['',' '],$s);
        if(preg_match('/[\x00-\x08\x0B-\x1F\x7F]/',$s))throw new InvalidArgumentException('Texto con caracteres de control no imprimibles');
        $b=@iconv('UTF-8','Windows-1252',$s);
        if($b===false||iconv('Windows-1252','UTF-8',$b)!==$s)throw new InvalidArgumentException('PDF piloto no admite algún carácter del registro; revisar soporte tipográfico sin modificar antecedentes');
        return $b;
    }
    private static function num(float $v):string {
        if(!is_finite($v))throw new InvalidArgumentException('Geometría gráfica inválida');
        return number_format($v,3,'.','');
    }
    private function cmd(string $s):void {$this->pages[$this->index]['body'].=$s."\n";}
    private function text(float $x,float $top,string $encoded,float $size=9,bool $bold=false):void {
        // All text arrives in WinAnsi; hexadecimal strings eliminate PDF syntax injection.
        $this->cmd('0.10 0.14 0.19 rg BT /'.($bold?'F2':'F1').' '.self::num($size).' Tf 1 0 0 1 '.self::num($x).' '.self::num($this->h-$top-$size).' Tm <'.bin2hex($encoded).'> Tj ET');
    }
    private function line(float $x,float $y,float $x2,float $y2,string $color='0.60 0.65 0.70',float $width=.5,string $dash='[]'):void {
        $this->cmd("$color RG ".self::num($width)." w $dash 0 d ".self::num($x).' '.self::num($this->h-$y).' m '.self::num($x2).' '.self::num($this->h-$y2).' l S [] 0 d');
    }
    private function rect(float $x,float $y,float $w,float $h,string $fill='1 1 1'):void {
        $this->cmd("$fill rg 0.68 0.72 0.76 RG 0.5 w ".self::num($x).' '.self::num($this->h-$y-$h).' '.self::num($w).' '.self::num($h).' re B');
    }
    private function lines(string $s,float $width,float $size):array {
        $n=max(1,(int)floor($width/($size*.6)));$out=[];
        foreach(explode("\n",self::enc($s)) as $line)foreach(explode("\n",wordwrap($line,$n,"\n",true)) as $part)$out[]=$part;
        return $out?:[''];
    }
    private function page(bool $continuation=false):void {
        if(count($this->pages)>=500)throw new InvalidArgumentException('Informe excede 500 páginas físicas; reducir selección');
        $this->pages[]=['w'=>$this->w,'h'=>$this->h,'body'=>''];$this->index=count($this->pages)-1;$this->y=24;
        $this->rect(self::M,$this->y,$this->w-2*self::M,23,'0.93 0.95 0.97');
        $this->text(self::M+8,$this->y+5,self::enc('BORRADOR DE PRUEBA - NO VÁLIDO'),12,true);$this->y+=30;
        $h=$this->header;
        $head=[$this->title,'OT: '.self::value($h['numero_ot']??$h['ot_id']??null).' | Generado UTC: '.$this->generated,
            'Cliente OT: '.self::value($h['cliente_ot']??null).' | Empresa actual: '.self::value($h['empresa_actual']??null),
            'Obra: '.self::value($h['obra_ot']??null),'Dirección obra: '.self::value($h['direccion_ot']??null).' | Comuna: '.self::value($h['comuna_ot']??null),
            $this->section.($continuation?' (continuación)':'')];
        foreach($head as $i=>$s){$sz=$i===0?11:8.5;foreach($this->lines($s,$this->w-2*self::M,$sz) as $l){$this->text(self::M,$this->y,$l,$sz,$i===0||$i===5);$this->y+=$sz+3;}}
        if($this->y>$this->h-235)throw new InvalidArgumentException('Encabezado excesivamente extenso para PDF piloto');
        $this->line(self::M,$this->y,$this->w-self::M,$this->y);$this->y+=8;
        if($continuation&&$this->densityHeader)$this->row($this->densityHeader,$this->densityWidths,7.5,true);
    }
    private function room(float $n):bool{return $this->y+$n<=$this->h-58;}
    private function paragraph(string $s,float $size=9,bool $bold=false):void {
        foreach($this->lines($s,$this->w-2*self::M,$size) as $l){if(!$this->room($size+4))$this->page(true);$this->text(self::M,$this->y,$l,$size,$bold);$this->y+=$size+3;}$this->y+=3;
    }
    private function row(array $cells,array $widths,float $size=8.5,bool $heading=false):void {
        $wrapped=[];foreach($cells as $i=>$v)$wrapped[]=$this->lines(self::value($v),$widths[$i]-8,$size);
        $lh=$size+2.5;$max=max(array_map('count',$wrapped));$pos=0;
        while($pos<$max){
            $cap=(int)floor(($this->h-58-$this->y-8)/$lh);
            if($cap<1||($pos===0&&$max<20&&$cap<$max)){$this->page(true);$cap=(int)floor(($this->h-58-$this->y-8)/$lh);}
            $take=min($cap,$max-$pos);if($take<1)throw new InvalidArgumentException('No hay espacio para tabla');
            $height=$take*$lh+8;$x=self::M;
            foreach($wrapped as $i=>$ls){$this->rect($x,$this->y,$widths[$i],$height,$heading?'0.90 0.93 0.95':($i===0?'0.96 0.97 0.98':'1 1 1'));
                for($j=0;$j<$take;$j++){
                    $labelLine=$i===0&&$pos>0?$ls[$j]??null:$ls[$pos+$j]??null;
                    if($labelLine!==null)$this->text($x+4,$this->y+4+$j*$lh,$labelLine,$size,$heading||$i===0);
                }
                $x+=$widths[$i];
            }$this->y+=$height;$pos+=$take;if($pos<$max)$this->page(true);
        }
    }
    private static function fields(array $v,array $labels=[]):string {
        $items=[];foreach($v as $k=>$x){if($x===null||$x==='')continue;$items[]=($labels[$k]??str_replace('_',' ',(string)$k)).': '.self::value($x);}return implode(' | ',$items);
    }
    private static function densityValue(mixed $v):?string {
        if($v===null)return null;if(!is_numeric($v)||!is_finite((float)$v))throw new InvalidArgumentException('Densidad inválida');
        // Display only: original kg/m³ untouched; provisional 3 decimals in g/cm³.
        return number_format((float)$v/1000,3,',','');
    }
    private function densities(array $p):void {
        $controls=$p['controles'];if(count($controls)<1||count($controls)>6)throw new InvalidArgumentException('Cantidad inválida de controles por grupo');
        $widths=[115,...array_fill(0,6,($this->w-2*self::M-115)/6)];
        $rows=[
            'Control Nº'=>static fn($r)=>$r['codigo'],
            'Identificación material (no ID muestra)'=>static fn($r)=>$r['contexto']['material']['identificacion']??null,
            'Profundidad controlada (cm)'=>static fn($r)=>$r['contexto']['punto']['profundidad_cm']??null,
            'Estructura'=>static fn($r)=>$r['contexto']['punto']['estructura']??null,
            'Capa'=>static fn($r)=>$r['contexto']['punto']['capa']??null,
            'Tipo de material'=>static fn($r)=>$r['contexto']['material']['tipo']??null,
            'Ubicación del control'=>static fn($r)=>implode(' / ',array_filter(array_intersect_key($r['contexto']['punto'],array_flip(['ubicacion','sector','kilometraje','lado'])),static fn($v)=>$v!==null&&$v!=='')),
            'D.C.H. (g/cm³)'=>static fn($r)=>self::densityValue($r['resultados']['dch_kg_m3']),
            'Humedad (%)'=>static fn($r)=>number_format((float)$r['resultados']['humedad_pct'],2,',',''),
            'D.C.S. (g/cm³)'=>static fn($r)=>self::densityValue($r['resultados']['dcs_kg_m3']),
            'D.M.C.S. (g/cm³)'=>static fn($r)=>self::densityValue($r['referencia']['valores']['dmcs_kg_m3']??null),
            'Máxima (g/cm³)'=>static fn($r)=>self::densityValue($r['referencia']['valores']['dmax_kg_m3']??null),
            'Mínima (g/cm³)'=>static fn($r)=>self::densityValue($r['referencia']['valores']['dmin_kg_m3']??null),
            'Compactación (%)'=>static fn($r)=>isset($r['resultados']['compactacion_pct'])?number_format((float)$r['resultados']['compactacion_pct'],2,',',''):null,
            'Densidad relativa (%)'=>static fn($r)=>isset($r['resultados']['densidad_relativa_pct'])?number_format((float)$r['resultados']['densidad_relativa_pct'],2,',',''):null,
            'Procedencia material'=>static fn($r)=>$r['contexto']['material']['procedencia']??null,
            'Fecha de ensayo'=>static fn($r)=>$r['fecha'],
            'Ejecutor'=>static fn($r)=>$r['contexto']['comunes']['ejecutor']??null,
            'Referencia'=>static fn($r)=>$r['referencia']['origen'].' #'.$r['referencia']['id'],
            'Resultado / versión'=>static fn($r)=>'#'.$r['resultado_id'].' v'.$r['version'],
        ];
        $this->densityHeader=['CAMPO',...array_pad(array_map(static fn($r)=>$r['codigo'],$controls),6,' ')];$this->densityWidths=$widths;
        $this->row($this->densityHeader,$widths,7.5,true);
        foreach($rows as $label=>$get){$values=array_map($get,$controls);$this->row([$label,...array_pad($values,6,' ')],$widths,7.5);}
        $this->paragraph('Nota(s): valores de densidad convertidos a g/cm³ solo para presentación. Redondeo piloto. Especificación y conformidad no evaluadas.',8);
        foreach($controls as $r){$ref=$r['referencia'];$src=$ref['origen']==='externo'?self::fields(array_intersect_key($ref['documento']??[],array_flip(['laboratorio','informe','version_documento','muestra','fecha_informe']))):implode(', ',array_map(static fn($s)=>'#'.$s['resultado_id'].' v'.$s['version'],$ref['fuentes']));
            $this->paragraph($r['codigo'].' — Ref. '.$ref['origen'].' #'.$ref['id'].'; '.$src.'; revisión #'.$r['revision']['evento_id'].'.',8);
        }
    }
    private function lab(array $r):void {
        $this->paragraph('Muestra: '.$r['muestra'].' (#'.$r['muestra_id'].') | Fecha de ensayo: '.$r['fecha'].' | Resultado #'.$r['resultado_id'].' v'.$r['version'].' | Revisión #'.$r['revision']['evento_id'],9,true);
        $this->paragraph(self::fields($r['material']));
        if($r['es_antecedente'])$this->paragraph('Antecedente: OT origen '.self::value($r['ot_origen']).' — '.$r['justificacion_antecedente']);
        $this->paragraph('Resultados',10,true);$this->paragraph(self::fields($r['resultados']));
        $this->paragraph('Determinaciones registradas',10,true);
        foreach($r['serie'] as $i=>$row){unset($row['curva']);$this->row([(string)($i+1),self::fields($row)],[38,$this->w-2*self::M-38],9);}
        foreach($r['fuentes']??[] as $s)if(isset($s['resultado_id']))$this->paragraph('Fuente: resultado #'.$s['resultado_id'].' v'.($s['version']??'—'),8);
        $this->notes($r);
    }
    private function notes(array $r):void {
        if(!empty($r['referencia_consultada']))$this->paragraph('Referencia consultada: '.$r['referencia_consultada'],8);
        foreach($r['avisos']??[] as $s)$this->paragraph('Nota: '.$s,8);
    }
    private function extra(array $p):void {
        $r=$p['registro'];$this->paragraph($r['codigo'].' | Fecha: '.$r['fecha'].' | Registro #'.$r['id'].' v'.$r['version'].' | Revisión #'.$r['revision']['evento_id'],9,true);
        if($r['material'])$this->paragraph(self::fields($r['material']));
        $this->paragraph(self::fields($r['campos'],$r['etiquetas']));
        if($r['resultados'])$this->paragraph('Resultados: '.self::fields($r['resultados']));
        if($p['tabla']){$this->paragraph($p['tabla']['nombre'],10,true);foreach($p['tabla']['filas'] as $i=>$row)$this->row([(string)($i+1),self::fields($row,$p['tabla']['columnas'])],[38,$this->w-2*self::M-38]);}
        $this->notes($r);
    }
    private function graph(array $g):void {
        $all=$g['marcadores'];foreach($g['series'] as $s)array_push($all,...$s['puntos']);
        if(!$all)throw new InvalidArgumentException('Gráfico sin datos');
        $tx=static function($v)use($g){if($g['log_x']&&$v<=0)throw new InvalidArgumentException('Eje logarítmico inválido');return $g['log_x']?log10($v):$v;};
        $xx=array_map(static fn($p)=>$tx($p['x']),$all);$yy=array_column($all,'y');$lo=min($xx);$hi=max($xx);$a=min($yy);$b=max($yy);
        if($g['log_x']){$lo=floor($lo);$hi=ceil($hi);}if($lo==$hi){$lo-=.5;$hi+=.5;}
        if($g['limites_y']!==null)[$a,$b]=$g['limites_y'];else{$pad=max(.01,($b-$a)*.08,abs($b)*.0001);$a-=$pad;$b+=$pad;}
        if(!$this->room(280))$this->page(true);
        $L=self::M+68;$R=$this->w-self::M-18;$T=$this->y+20;$B=$T+212;
        $X=static fn($x)=>$L+($R-$L)*($tx($x)-$lo)/($hi-$lo);$Y=static fn($y)=>$B-($B-$T)*($y-$a)/($b-$a);
        $this->text($L,$T-15,self::enc($g['eje_y']),9,true);
        for($i=0;$i<=5;$i++){$v=$a+($b-$a)*$i/5;$y=$Y($v);$this->line($L,$y,$R,$y);$this->text(self::M,$y-4,self::enc(number_format($v,2,',','')),8);}
        for($i=0;$i<=5;$i++){$v=$lo+($hi-$lo)*$i/5;$x=$g['log_x']?10**$v:$v;$px=$X($x);$this->line($px,$T,$px,$B);$this->text($px-18,$B+5,self::enc(sprintf('%.4g',$x)),8);}
        $colors=['0.10 0.28 0.44','0.60 0.24 0.10','0.14 0.42 0.25','0.40 0.23 0.50'];$dashes=['[]','[7 3]','[2 3]','[9 3 2 3]'];
        foreach($g['series'] as $i=>$s){$prev=null;$color=$colors[$i%4];foreach($s['puntos'] as $p){$x=$X($p['x']);$y=$Y($p['y']);if($prev)$this->line($prev[0],$prev[1],$x,$y,$color,1.6,$dashes[$i%4]);$this->rect($x-1.5,$y-1.5,3,3,$color);$prev=[$x,$y];}}
        foreach($g['marcadores'] as $p){$x=$X($p['x']);$y=$Y($p['y']);$this->line($x-4,$y-4,$x+4,$y+4,'0 0 0',1.4);$this->line($x-4,$y+4,$x+4,$y-4,'0 0 0',1.4);}
        $this->text($L,$B+19,self::enc($g['eje_x']),9,true);$this->y=$B+35;
        foreach($g['series'] as $i=>$s)$this->paragraph(($i+1).'. '.$s['nombre'].' — '.['continua','segmentada','punteada','mixta'][$i%4],8);
        foreach($g['marcadores'] as $m)$this->paragraph('X: '.$m['nombre'].' ('.self::value($m['x']).' / '.self::value($m['y']).')',8);
        $this->paragraph($g['nota'],8);
    }
    private function profile(array $p):void {
        if(!$this->room(255))$this->page(true);$top=$this->y+12;$bottom=$top+210;$span=$p['hasta_m']-$p['desde_m'];if($span<=0)throw new InvalidArgumentException('Perfil inválido');
        $Y=static fn($d)=>$top+($bottom-$top)*($d-$p['desde_m'])/$span;
        foreach($p['estratos'] as $i=>$r){$y=$Y($r['desde_m']);$hh=$Y($r['hasta_m'])-$y;$this->rect(105,$y,145,$hh,$i%2?'0.85 0.88 0.90':'0.68 0.73 0.77');if($hh>12)$this->text(160,$y+$hh/2-4,'E'.($i+1),8);$this->text(290,$top+20*$i,self::enc('E'.($i+1).' | '.self::value($r['desde_m']).' - '.self::value($r['hasta_m']).' m'),9);}
        for($i=0;$i<=5;$i++){$d=$p['desde_m']+$span*$i/5;$y=$Y($d);$this->line(91,$y,105,$y);$this->text(42,$y-4,self::enc(number_format($d,2,',','').' m'),8);}
        foreach($p['muestras'] as $s){$y=$Y($s['desde_m']);$z=$Y($s['hasta_m']);$this->line(260,$y,260,$z,'0.60 0.24 0.10',3);$this->rect(258,($y+$z)/2-2,4,4,'0.60 0.24 0.10');}
        foreach($p['napa_observada'] as $s){$y=$Y($s['profundidad_m']);$this->line(105,$y,280,$y,'0.10 0.28 0.44',1.5,'[7 3]');}
        $this->text(290,$top+145,self::enc('Napa: línea discontinua'),9);$this->text(290,$top+163,self::enc('Muestras: marca lateral'),9);
        $this->y=$bottom+12;foreach($p['estratos'] as $i=>$r)$this->paragraph('E'.($i+1).' — '.$r['codigo'].' | Color declarado: '.$r['color'],8);
        $this->paragraph('Perfil esquemático proporcional. Simbología pendiente de validación. Consultar tablas para fechas, muestras y descripciones.',8);
    }
    private function section(array $p):void {
        $this->densityHeader=[];$this->densityWidths=[];$this->header=$p['encabezado'];$this->w=841.89;$this->h=595.28;
        $names=['S01'=>'Granulometría','S02'=>'Humedad','S03'=>'Límite líquido','S04'=>'Límite plástico','S09'=>'Proctor normal','S10'=>'Proctor modificado','S11'=>'Densidad mínima','S12'=>'Densidad máxima','S13'=>'CBR','S14'=>'Densidad nuclear','S15'=>'Densidad cono de arena','S16'=>'Exploración / estratigrafía','S17'=>'Infiltración','S18'=>'Cono dinámico','S35'=>'Absorción','S36'=>'Penetrómetro','S37'=>'Espesor de carpetas','S38'=>'Condición de filtro'];
        $this->section=$names[$p['metodo']]??$p['metodo'];
        if($p['seccion']==='densidades'){$this->w=595.28;$this->h=841.89;$this->section.=' — cuadrícula de seis controles';}
        if($p['seccion']==='grafico')$this->section=$p['grafico']['titulo'];
        if($p['seccion']==='perfil')$this->section='Perfil estratigráfico — tramo '.$p['perfil']['tramo'];
        $this->page();
        switch($p['seccion']){
            case 'densidades':$this->densities($p);break;
            case 'laboratorio':$this->lab($p['ensayo']);break;
            case 'complementario':$this->extra($p);break;
            case 'grafico':case 'perfil':
                $r=$p['origen_grafico'];$this->paragraph($r['identificacion'].' | Fecha: '.$r['fecha'].' | Registro #'.$r['id'].' v'.$r['version'].' | Revisión #'.$r['revision']['evento_id'],9,true);
                if($r['es_antecedente'])$this->paragraph('Antecedente: OT '.self::value($r['ot_origen']).' — '.$r['justificacion'],8);
                if($p['seccion']==='grafico')$this->graph($p['grafico']);else $this->profile($p['perfil']);
                break;
            default:throw new InvalidArgumentException('Sección PDF no soportada');
        }
    }
    private function finish():string {
        $total=count($this->pages);$objects=[1=>'<< /Type /Catalog /Pages 2 0 R >>',2=>'',3=>'<< /Type /Font /Subtype /Type1 /BaseFont /Courier /Encoding /WinAnsiEncoding >>',4=>'<< /Type /Font /Subtype /Type1 /BaseFont /Courier-Bold /Encoding /WinAnsiEncoding >>'];$kids=[];
        foreach($this->pages as $i=>$page){
            $this->index=$i;$this->w=$page['w'];$this->h=$page['h'];$this->line(self::M,$this->h-48,$this->w-self::M,$this->h-48);
            $this->text(self::M,$this->h-40,self::enc('Página '.($i+1).' de '.$total.' | Piloto - sin firma ni número oficial'),8);
            if($i===$total-1)$this->text(self::M,$this->h-26,self::enc('FIN DEL INFORME PRELIMINAR - NO VÁLIDO'),9,true);
            $id=5+2*$i;$kids[]="$id 0 R";$stream=$this->pages[$i]['body'];
            $objects[$id]='<< /Type /Page /Parent 2 0 R /MediaBox [0 0 '.self::num($page['w']).' '.self::num($page['h']).'] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents '.($id+1).' 0 R >>';
            $objects[$id+1]="<< /Length ".strlen($stream)." >>\nstream\n".$stream."endstream";
        }
        $objects[2]='<< /Type /Pages /Count '.$total.' /Kids ['.implode(' ',$kids).'] >>';
        ksort($objects);$pdf="%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";$offsets=[0];
        foreach($objects as $id=>$object){$offsets[$id]=strlen($pdf);$pdf.="$id 0 obj\n$object\nendobj\n";}
        $xref=strlen($pdf);$size=count($objects)+1;$pdf.="xref\n0 $size\n0000000000 65535 f \n";
        for($i=1;$i<$size;$i++)$pdf.=sprintf("%010d 00000 n \n",$offsets[$i]);
        return $pdf."trailer\n<< /Size $size /Root 1 0 R >>\nstartxref\n$xref\n%%EOF\n";
    }
}
