<?php
declare(strict_types=1);

// Binary KF8 writer for reflowable books produced by Atreyu.
final class Kf8 {
    private const ABSENT = 0xffffffff;
    private const OPF = 'OEBPS/package.opf';
    private array $records = [''];
    private array $metadata = [];
    private array $images = [];
    private ?int $cover = null;
    private ?int $thumbnail = null;

    private static function thumbnail(string $bytes, array $info): ?string {
        if (!function_exists('imagecreatefromstring') || !function_exists('imagejpeg')) return null;
        $pixels = $info[0]*$info[1];
        $limit = ini_get('memory_limit');
        if ($pixels>8000000 || ($limit!=='-1' && function_exists('ini_parse_quantity')
            && ini_parse_quantity($limit)<memory_get_usage(true)+$pixels*8+16777216)) return null;
        $source = @imagecreatefromstring($bytes);
        if (!$source) return null;
        $scale = min(160/$info[0],256/$info[1],1);
        $width = max(1,(int)round($scale*$info[0]));
        $height = max(1,(int)round($scale*$info[1]));
        $thumb = imagecreatetruecolor($width,$height);
        imagefill($thumb,0,0,imagecolorallocate($thumb,255,255,255));
        imagecopyresampled($thumb,$source,0,0,0,0,$width,$height,$info[0],$info[1]);
        ob_start();
        try {
            return imagejpeg($thumb,null,85) ? ob_get_contents() : null;
        } finally { ob_end_clean(); }
    }

    private static function aligned(string $bytes): string {
        return $bytes.str_repeat("\0", (-strlen($bytes)) & 3);
    }

    private static function variable(int $value): string {
        $bytes = chr(128 | ($value & 127));
        while (($value >>= 7) > 0) $bytes = chr($value & 127).$bytes;
        return $bytes;
    }

    private static function base32(int $n): string {
        return str_pad(strtoupper(base_convert((string)$n, 10, 32)), 4, '0', STR_PAD_LEFT);
    }

    private static function label(string &$pool, string $text): int {
        $offset = strlen($pool);
        $pool .= self::variable(strlen($text)).$text;
        if (strlen($pool)>64512) throw new RuntimeException('El índice de esta edición supera el límite de etiquetas KF8.');
        return $offset;
    }

    // TAGX defines the meaning and cardinality of each field in a row.
    private function index(array $tags, int $control, array $rows, string $pool=''): int {
        if (!$rows) return self::ABSENT;
        $first = count($this->records);
        $tagx = 'TAGX'.pack('NN', 16+4*count($tags), 1);
        foreach ($tags as [$tag,$arity,$mask]) $tagx .= pack('C4',$tag,$arity,$mask,0);
        $tagx .= pack('N',1);
        $geometry = '';
        $directory = 'IDXT';
        $blocks = [];
        foreach (array_chunk($rows, 512) as $group) {
            $entries = '';
            $locations = 'IDXT';
            foreach ($group as [$key,$values]) {
                $locations .= pack('n',192+strlen($entries));
                $entries .= chr(strlen($key)).$key.chr($control);
                foreach ($values as $number) $entries .= self::variable($number);
            }
            $entries = self::aligned($entries);
            $header = 'INDX'.pack('N*',192,0,1,0,192+strlen($entries),count($group),self::ABSENT,self::ABSENT);
            $blocks[] = str_pad($header,192,"\0").$entries.self::aligned($locations);
            $directory .= pack('n',192+strlen($tagx)+strlen($geometry));
            $geometry .= chr(strlen($key)).$key.pack('n',count($group));
        }
        $geometry = self::aligned($geometry);
        $header = 'INDX'.pack('N*',192,0,0,2,192+strlen($tagx)+strlen($geometry),
            count($blocks),65001,self::ABSENT,count($rows),0,0,0,(int)($pool!==''));
        $header = str_pad($header,180,"\0").pack('N3',192,0,0);
        $this->records[] = $header.$tagx.$geometry.self::aligned($directory);
        array_push($this->records,...$blocks);
        if ($pool!=='') $this->records[] = self::aligned($pool);
        return $first;
    }

    private function package(ZipArchive $zip): array {
        $opf = epub_xml((string)$zip->getFromName(self::OPF),self::OPF);
        foreach (['title','creator','publisher','language','identifier'] as $name) {
            $this->metadata[$name] = trim($opf->getElementsByTagNameNS('*',$name)->item(0)->textContent ?? '');
        }
        $manifest = [];
        foreach ($opf->getElementsByTagNameNS('*','item') as $item) {
            $path = epub_resolve(self::OPF,$item->getAttribute('href'))[0];
            $manifest[$item->getAttribute('id')] = $path;
            $mime = $item->getAttribute('media-type');
            if (!str_starts_with($mime,'image/')) continue;
            if (!in_array($mime,['image/png','image/jpeg','image/gif'],true))
                throw new RuntimeException('Para AZW3 utiliza imágenes JPG o PNG, también en el logotipo editorial.');
            if ($item->getAttribute('properties')==='cover-image') $this->cover = count($this->images);
            $this->images[$path] = 'kindle:embed:'.self::base32(count($this->images)+1).'?mime='.$mime;
        }
        $pages = [];
        foreach ($opf->getElementsByTagNameNS('*','itemref') as $ref) {
            $path = $manifest[$ref->getAttribute('idref')];
            $pages[$path] = count($pages);
        }
        if (!$pages || !isset($manifest['css'],$manifest['ncx'])) throw new RuntimeException('Se requiere una edición de Atreyu con índice y estilos.');
        $toc = [];
        $ncx = epub_xml((string)$zip->getFromName($manifest['ncx']),$manifest['ncx']);
        foreach ($ncx->getElementsByTagNameNS('*','navPoint') as $point) {
            $src = $point->getElementsByTagNameNS('*','content')->item(0)->getAttribute('src');
            $target = epub_resolve($manifest['ncx'],$src)[0];
            if (isset($pages[$target])) $toc[$pages[$target]] = $point->getElementsByTagNameNS('*','text')->item(0)->textContent;
        }
        return [$pages,$toc,(string)$zip->getFromName($manifest['css'])];
    }

    private function page(ZipArchive $zip, string $path, array $pages): array {
        $doc = epub_xml((string)$zip->getFromName($path),$path);
        foreach ($doc->getElementsByTagNameNS('*','img') as $image) {
            $src = epub_resolve($path,$image->getAttribute('src'))[0];
            $image->setAttribute('src',$this->images[$src] ?? throw new RuntimeException('Falta una imagen del libro.'));
        }
        foreach ($doc->getElementsByTagNameNS('*','link') as $link)
            $link->setAttribute('href','kindle:flow:0001?mime=text/css');
        foreach ($doc->getElementsByTagNameNS('*','a') as $link) {
            $href = $link->getAttribute('href');
            if (preg_match('~^https?://~i',$href)) continue;
            $target = epub_resolve($path,$href)[0];
            if (isset($pages[$target])) $link->setAttribute('href','kindle:pos:fid:'.self::base32($pages[$target]).':off:0000000000');
        }
        $body = $doc->getElementsByTagNameNS('*','body')->item(0);
        $aid = self::base32($pages[$path]+1);
        $body->setAttribute('aid',$aid);
        $xml = $doc->saveXML($doc->documentElement);
        $start = strpos($xml,'>',strpos($xml,'<body'))+1;
        $end = strrpos($xml,'</body>');
        if ($end<=$start) throw new RuntimeException('Página sin contenido en el EPUB.');
        return [substr($xml,0,$start).substr($xml,$end),substr($xml,$start,$end-$start),$start,$aid];
    }

    public function write(ZipArchive $zip, string $output): void {
        [$pages,$toc,$css] = $this->package($zip);
        $text = $selectors = $labels = '';
        $skeletons = $fragments = $navigation = [];
        foreach ($pages as $path=>$fid) {
            [$shell,$body,$insertion,$aid] = $this->page($zip,$path,$pages);
            $start = strlen($text);
            $length = strlen($shell);
            $skeletons[] = [sprintf('SKEL%010d',$fid),[1,1,$start,$length,$start,$length]];
            $selector = self::label($selectors,"P-//*[@aid='$aid']");
            $fragments[] = [sprintf('%010d',$start+$insertion),[$selector,$fid,$fid,0,strlen($body)]];
            $text .= $shell.$body;
            if (isset($toc[$fid])) {
                $label = self::label($labels,$toc[$fid]);
                $navigation[] = [sprintf('%03X',count($navigation)),[$start+$insertion,strlen($body),$label,0,$fid,0]];
            }
        }
        $htmlSize = strlen($text);
        $text .= $css;
        $size = strlen($text);
        // Uncompressed PalmDOC records. Offsets in all indices are UTF-8 byte positions.
        for ($pos=0;$pos<$size;$pos+=4096) $this->records[] = substr($text,$pos,4096);
        unset($text);
        $count = count($this->records)-1;
        $fragment = $this->index([[2,1,1],[3,1,2],[4,1,4],[6,2,8]],15,$fragments,$selectors);
        $skeleton = $this->index([[1,1,3],[6,2,12]],10,$skeletons);
        $ncx = $this->index([[1,1,1],[2,1,2],[3,1,4],[4,1,8],[6,2,128]],143,$navigation,$labels);
        $resource = count($this->records);
        $thumb = null;
        foreach (array_keys($this->images) as $number=>$path) {
            $data = $zip->getFromName($path);
            if (!$data || !($info = @getimagesizefromstring($data))) throw new RuntimeException('Imagen de la edición dañada.');
            $this->records[] = $data;
            if ($number===$this->cover) $thumb = self::thumbnail($data,$info);
        }
        if ($thumb) {
            $this->thumbnail = count($this->images);
            $this->records[] = $thumb;
        }
        $fdst = count($this->records);
        $this->records[] = 'FDST'.pack('N*',12,2,0,$htmlSize,$htmlSize,$size);
        $this->records[] = 'FLIS'.pack('NnnN*',8,65,0,0,self::ABSENT,1,3,3,1,self::ABSENT);
        $this->records[] = 'FCIS'.pack('N*',20,16,1,0,$size,0,32,8,1,1,0);
        $this->records[] = "\xe9\x8e\r\n";
        $this->records[0] = $this->header($size,$count,$resource,$fdst,$ncx,$fragment,$skeleton);
        $this->save($output);
    }

    private function header(int $size,int $count,int $resource,int $fdst,int $ncx,int $fragment,int $skeleton): string {
        $meta = $this->metadata;
        $title = $meta['title'];
        $fields = [100=>$meta['creator'],101=>$meta['publisher'],112=>$meta['identifier'],
            501=>'EBOK',503=>$title,524=>$meta['language'],125=>pack('N',$fdst-$resource)];
        if ($this->cover!==null) {
            $fields[201] = pack('N',$this->cover);
            if ($this->thumbnail!==null) $fields[202] = pack('N',$this->thumbnail);
            $fields[203] = pack('N',0);
        }
        $extra = '';
        foreach ($fields as $tag=>$value) $extra .= pack('NN',$tag,8+strlen($value)).$value;
        $exth = self::aligned('EXTH'.pack('NN',12+strlen($extra),count($fields)).$extra);
        $lang = ['es'=>0x40a,'en'=>0x409,'de'=>0x407,'it'=>0x410,'fr'=>0x40c,'pt'=>0x816];
        $language = $lang[substr($meta['language'],0,2)] ?? 0;
        $header = pack('nnNnnN',1,0,$size,$count,4096,0).'MOBI';
        $header .= pack('N*',264,2,65001,random_int(1,0x7fffffff),8).str_repeat("\xff",40);
        $header .= pack('N*',$count+1,280+strlen($exth),strlen($title),$language,0,0,8,$resource,0,0,0,0,0x50);
        $header = str_pad($header,168,"\0").pack('N',self::ABSENT);
        $header = str_pad($header,192,"\0").pack('N*',$fdst,2,$fdst+2,1,$fdst+1,1,0,0,self::ABSENT,0,0,0,0,
            $ncx,$fragment,$skeleton,self::ABSENT,self::ABSENT,self::ABSENT,0,0,0);
        return self::aligned($header.$exth.$title.str_repeat("\0",1024));
    }

    private function save(string $output): void {
        $count = count($this->records);
        if ($count>65535) throw new RuntimeException('La edición excede el límite de registros KF8.');
        $time = time()+2082844800;
        $pdb = str_pad('Atreyu',32,"\0").pack('nnN6',0,0,$time,$time,0,0,0,0).'BOOKMOBI'.pack('NNn',2*$count,0,$count);
        $offset = 80+8*$count;
        foreach ($this->records as $i=>$record) {
            $pdb .= pack('NN',$offset,2*$i);
            $offset += strlen($record);
        }
        $stream = fopen($output,'xb');
        if (!$stream) throw new RuntimeException('No se pudo crear el archivo AZW3.');
        try {
            $directory = $pdb."\0\0";
            if (fwrite($stream,$directory)!==strlen($directory)) throw new RuntimeException('Directorio AZW3 incompleto.');
            foreach ($this->records as $bytes) {
                if (fwrite($stream,$bytes)!==strlen($bytes)) throw new RuntimeException('Escritura AZW3 incompleta.');
            }
        } finally { fclose($stream); }
    }
}

function kindle_azw3(string $input,string $output): void {
    $zip = new ZipArchive();
    if ($zip->open($input,ZipArchive::RDONLY)!==true) throw new RuntimeException('No se pudo leer el EPUB.');
    try { (new Kf8())->write($zip,$output); }
    finally { $zip->close(); }
}
