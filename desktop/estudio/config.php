<?php
declare(strict_types=1);
require_once __DIR__.'/SharedGuard.php';

const APP_NAME = 'Atreyu EPUB Studio';
const APP_VERSION = '3.0.0-rc5-desktop';
define('LIBRARY_BASE', getenv('ATREYU_DIR'));
define('STORAGE_DIR', LIBRARY_BASE . '/storage');
define('DATA_FILE', STORAGE_DIR . '/database.json');
const DEFAULT_LOGO = __DIR__ . '/assets/atreyu-logo.png';
const DEFAULT_WHITE_LOGO = __DIR__ . '/assets/atreyu-logo-white.png';
const MAX_MANUSCRIPT_BYTES = 25 * 1024 * 1024;
const MAX_IMAGE_BYTES = 20 * 1024 * 1024;

function app_languages(): array {
    return [
        'es' => ['name'=>'Español','locale'=>'es-ES','contents'=>'CONTENIDO','title_page'=>'Página del título','copyright'=>'Derechos de autor','thanks_title'=>'GRACIAS POR LEER','website'=>'Visita la web oficial','chapter'=>'Capítulo'],
        'it' => ['name'=>'Italiano','locale'=>'it-IT','contents'=>'INDICE','title_page'=>'Pagina del titolo','copyright'=>'Diritti d’autore','thanks_title'=>'GRAZIE PER AVER LETTO','website'=>'Visita il sito ufficiale','chapter'=>'Capitolo'],
        'pt' => ['name'=>'Português','locale'=>'pt-PT','contents'=>'CONTEÚDO','title_page'=>'Página de título','copyright'=>'Direitos de autor','thanks_title'=>'OBRIGADO PELA LEITURA','website'=>'Visite o site oficial','chapter'=>'Capítulo'],
        'en' => ['name'=>'English','locale'=>'en-US','contents'=>'CONTENTS','title_page'=>'Title Page','copyright'=>'Copyright','thanks_title'=>'THANK YOU FOR READING','website'=>'Visit the official website','chapter'=>'Chapter'],
        'fr' => ['name'=>'Français','locale'=>'fr-FR','contents'=>'SOMMAIRE','title_page'=>'Page de titre','copyright'=>'Droits d’auteur','thanks_title'=>'MERCI POUR VOTRE LECTURE','website'=>'Visitez le site officiel','chapter'=>'Chapitre'],
        'de' => ['name'=>'Deutsch','locale'=>'de-DE','contents'=>'INHALT','title_page'=>'Titelseite','copyright'=>'Urheberrecht','thanks_title'=>'VIELEN DANK FÜRS LESEN','website'=>'Besuchen Sie die offizielle Website','chapter'=>'Kapitel'],
    ];
}

function default_end_texts(): array {
    return [
        'es'=>[
            'thanks'=>'Gracias por acompañar esta historia hasta la última página. Para el autor y la editorial, que hayas dedicado tu tiempo a este libro ya es importante.',
            'review'=>'Si te apetece compartir tu experiencia, puedes dejar una reseña honesta en la tienda o plataforma donde adquiriste el libro. Tu opinión, sea cual sea, ayuda a otros lectores a decidir si esta historia es para ellos.',
            'web'=>'Para conocer otras obras, novedades y próximos lanzamientos, puedes visitar la web oficial.'
        ],
        'it'=>[
            'thanks'=>'Grazie per aver accompagnato questa storia fino all’ultima pagina. Per l’autore e l’editore, il tempo che hai dedicato a questo libro è già importante.',
            'review'=>'Se desideri condividere la tua esperienza, puoi lasciare una recensione onesta nel negozio o sulla piattaforma in cui hai acquistato il libro. La tua opinione, qualunque essa sia, aiuta altri lettori a capire se questa storia fa per loro.',
            'web'=>'Per scoprire altre opere, novità e prossime uscite, puoi visitare il sito ufficiale.'
        ],
        'pt'=>[
            'thanks'=>'Obrigado por acompanhar esta história até à última página. Para o autor e a editora, o tempo que dedicou a este livro já é importante.',
            'review'=>'Se quiser partilhar a sua experiência, pode deixar uma avaliação honesta na loja ou plataforma onde adquiriu o livro. A sua opinião, seja ela qual for, ajuda outros leitores a decidir se esta história é para eles.',
            'web'=>'Para conhecer outras obras, novidades e próximos lançamentos, visite o site oficial.'
        ],
        'en'=>[
            'thanks'=>'Thank you for staying with this story to the final page. For the author and publisher, the time you have given this book already matters.',
            'review'=>'If you would like to share your experience, you may leave an honest review on the store or platform where you obtained the book. Whatever your opinion, it helps other readers decide whether this story is right for them.',
            'web'=>'To discover other books, news and forthcoming releases, visit the official website.'
        ],
        'fr'=>[
            'thanks'=>'Merci d’avoir accompagné cette histoire jusqu’à la dernière page. Pour l’auteur et l’éditeur, le temps que vous avez consacré à ce livre compte déjà beaucoup.',
            'review'=>'Si vous souhaitez partager votre expérience, vous pouvez laisser un avis honnête sur la boutique ou la plateforme où vous avez obtenu le livre. Quel que soit votre avis, il aide d’autres lecteurs à savoir si cette histoire peut leur plaire.',
            'web'=>'Pour découvrir d’autres livres, les nouveautés et les prochaines parutions, visitez le site officiel.'
        ],
        'de'=>[
            'thanks'=>'Vielen Dank, dass Sie diese Geschichte bis zur letzten Seite begleitet haben. Für Autor und Verlag ist die Zeit, die Sie diesem Buch gewidmet haben, bereits von großer Bedeutung.',
            'review'=>'Wenn Sie Ihre Erfahrung teilen möchten, können Sie in dem Shop oder auf der Plattform, über die Sie das Buch erhalten haben, eine ehrliche Rezension hinterlassen. Ihre Meinung – ganz gleich, wie sie ausfällt – hilft anderen Lesern bei der Entscheidung, ob diese Geschichte zu ihnen passt.',
            'web'=>'Weitere Bücher, Neuigkeiten und kommende Veröffentlichungen finden Sie auf der offiziellen Website.'
        ],
    ];
}

function ensure_storage(): void {
    $dirs = [STORAGE_DIR, STORAGE_DIR.'/publishers', STORAGE_DIR.'/author-photos', STORAGE_DIR.'/covers', STORAGE_DIR.'/print-covers', STORAGE_DIR.'/print-interiors', STORAGE_DIR.'/manuscripts', STORAGE_DIR.'/epubs', STORAGE_DIR.'/backups', STORAGE_DIR.'/tmp', STORAGE_DIR.'/drafts', STORAGE_DIR.'/editorial-files'];
    foreach ($dirs as $dir) {
        if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new RuntimeException('No se pudo crear el directorio: '.$dir);
        }
    }
}

function initial_database(): array {
    return [
        'meta'=>['version'=>APP_VERSION,'created_at'=>gmdate('c'),'creative_schema'=>3],
        'creative_projects'=>[],
        'admin'=>null,
        'settings'=>['default_year'=>(int)date('Y'),'save_manuscript'=>true],
        'publishers'=>[[
            'id'=>'pub_atreyu',
            'name'=>'Atreyu Servicios Digitales',
            'copyright_holder'=>'Francisco Javier González Rolo',
            'logo'=>'assets/atreyu-logo.png',
            'white_logo'=>'assets/atreyu-logo-white.png',
            'languages'=>array_keys(app_languages()),
            'texts'=>default_end_texts(),
            'created_at'=>gmdate('c'),
            'updated_at'=>gmdate('c')
        ]],
        'authors'=>[],
        'series'=>[],
        'projects'=>[],
        'builds'=>[],
        'print_editions'=>[],
        'print_packages'=>[],
        'print_publications'=>[],
        'editorial_files'=>[]
    ];
}

// Before the first additive schema/version migration, retain the exact previous catalogue.
function migration_snapshot(string $raw):void {
    $dir=STORAGE_DIR.'/backups/migrations';
    if(!is_dir($dir)&&!mkdir($dir,0700,true)&&!is_dir($dir))throw new RuntimeException('No se pudo crear copia de migración.');
    $hash=hash('sha256',$raw);$path=$dir.'/'.$hash.'.json';
    if(is_file($path)){if(hash_file('sha256',$path)!==$hash)throw new RuntimeException('Copia de migración dañada.');return;}
    $tmp=tempnam($dir,'migration-');
    if($tmp===false)throw new RuntimeException('No se pudo reservar copia de migración.');
    try{
        if(file_put_contents($tmp,$raw,LOCK_EX)!==strlen($raw)||hash_file('sha256',$tmp)!==$hash)throw new RuntimeException('No se pudo verificar la copia previa a migración.');
        @chmod($tmp,0600);
        if(!rename($tmp,$path))throw new RuntimeException('No se pudo activar la copia previa a migración.');
    }finally{if(is_file($tmp))@unlink($tmp);}
}
function load_db(): array {
    if(getenv('ATREYU_SHARED')==='1'&&!shared_lease_matches(LIBRARY_BASE,(string)getenv('ATREYU_LEASE')))throw new RuntimeException('Biblioteca compartida no disponible o en conflicto. No se creará otra biblioteca.');
    ensure_storage();
    if (!file_exists(DATA_FILE)) {
        save_db(initial_database());
    }
    $raw = file_get_contents(DATA_FILE);
    if(getenv('ATREYU_SHARED')==='1')$GLOBALS['atreyu_db_revision']=hash('sha256',(string)$raw);
    $data = json_decode((string)$raw, true);
    if (!is_array($data)) {
        throw new RuntimeException('La base de datos JSON está dañada.');
    }

    // Migraciones compatibles hacia atrás. Las instalaciones existentes se
    // actualizan automáticamente sin perder editoriales, autores, series,
    // proyectos, manuscritos ni EPUB generados.
    $changed = false;
    if (!isset($data['editorial_files']) || !is_array($data['editorial_files'])) { $data['editorial_files']=[]; $changed=true; }
    if (!isset($data['print_publications']) || !is_array($data['print_publications'])) {
        $data['print_publications'] = [];
        $changed = true;
    }
    if (!isset($data['builds']) || !is_array($data['builds'])) {
        $data['builds'] = [];
        $changed = true;
    }
    if (!isset($data['projects']) || !is_array($data['projects'])) {
        $data['projects'] = [];
        $changed = true;
    }
    if (!isset($data['print_editions']) || !is_array($data['print_editions'])) {
        $data['print_editions'] = [];
        $changed = true;
    }
    if (!isset($data['print_packages']) || !is_array($data['print_packages'])) {
        $data['print_packages'] = [];
        $changed = true;
    }
    foreach ($data['publishers'] as $k => $publisher) {
        if (!array_key_exists('white_logo', $publisher)) {
            $data['publishers'][$k]['white_logo'] = (($publisher['id'] ?? '') === 'pub_atreyu' && is_file(DEFAULT_WHITE_LOGO)) ? 'assets/atreyu-logo-white.png' : '';
            $changed = true;
        }
    }
    foreach ($data['authors'] as $k => $author) {
        if (!array_key_exists('photo', $author)) {
            $data['authors'][$k]['photo'] = '';
            $changed = true;
        }
        if (!array_key_exists('biographies', $author) || !is_array($author['biographies'])) {
            $legacy = trim((string)($author['biography'] ?? ''));
            $data['authors'][$k]['biographies'] = $legacy !== '' ? ['es'=>$legacy] : [];
            $changed = true;
        }
        if (!array_key_exists('photo_updated_at', $author)) {
            $data['authors'][$k]['photo_updated_at'] = !empty($author['photo']) ? ($author['updated_at'] ?? gmdate('c')) : null;
            $changed = true;
        }
    }
    foreach ($data['print_packages'] as $k => $pkg) {
        $defaults = [
            'back_cover_mode'=>'editorial',
            'book_review'=>'',
            'use_author_photo'=>true,
            'use_author_bio'=>true,
            'author_id'=>'',
            'author_photo'=>'',
            'author_biography'=>'',
            'publisher_white_logo'=>''
        ];
        foreach ($defaults as $field=>$value) {
            if (!array_key_exists($field, $pkg)) {
                $data['print_packages'][$k][$field] = $value;
                $changed = true;
            }
        }
    }
    foreach ($data['projects'] as $k => $project) {
        if (!array_key_exists('legal_notice_mode', $project)) {
            $data['projects'][$k]['legal_notice_mode'] = 'fiction';
            $changed = true;
        }
        if (!array_key_exists('legal_notice_custom', $project)) {
            $data['projects'][$k]['legal_notice_custom'] = '';
            $changed = true;
        }
    }
    foreach ($data['builds'] as $k => $build) {
        if (!array_key_exists('is_published', $build)) {
            $data['builds'][$k]['is_published'] = false;
            $changed = true;
        }
        if (!array_key_exists('publication_date', $build)) {
            $data['builds'][$k]['publication_date'] = '';
            $changed = true;
        }
        if (!array_key_exists('publication_updated_at', $build)) {
            $data['builds'][$k]['publication_updated_at'] = null;
            $changed = true;
        }
    }
    if(!array_key_exists('creative_projects',$data)){$data['creative_projects']=[];$changed=true;}
    elseif(!is_array($data['creative_projects']))throw new RuntimeException('Catálogo creativo dañado. No se modificará.');
    if (!isset($data['meta']) || !is_array($data['meta'])) {
        $data['meta'] = [];
        $changed = true;
    }
    if (($data['meta']['version'] ?? '') !== APP_VERSION) {
        $data['meta']['version'] = APP_VERSION;
        $data['meta']['updated_at'] = gmdate('c');
        $changed = true;
    }
    if(($data['meta']['creative_schema']??0)>3)throw new RuntimeException('Biblioteca de una versión posterior. Actualiza Atreyu.');
    if(($data['meta']['creative_schema']??0)!==3){$data['meta']['creative_schema']=3;$changed=true;}
    if ($changed) {
        migration_snapshot((string)$raw);
        save_db($data);
    }
    return $data;
}

function save_db(array $data): void {
    if(getenv('ATREYU_SHARED')==='1'&&!shared_lease_matches(LIBRARY_BASE,(string)getenv('ATREYU_LEASE')))throw new RuntimeException('Biblioteca compartida en conflicto. No se guardará.');
    ensure_storage();
    $tmp = DATA_FILE.'.tmp';
    $json = json_encode($data, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    if ($json === false) throw new RuntimeException('No se pudo serializar la base de datos.');
    $fp = fopen($tmp, 'c');
    if (!$fp) throw new RuntimeException('No se pudo abrir el archivo temporal de datos.');
    try {
        if (!flock($fp, LOCK_EX)) throw new RuntimeException('No se pudo bloquear la base de datos.');
        ftruncate($fp, 0);
        if (fwrite($fp, $json)!==strlen($json)) throw new RuntimeException('Espacio insuficiente para guardar la biblioteca.');
        fflush($fp);
        flock($fp, LOCK_UN);
    } finally { fclose($fp); }
    if(getenv('ATREYU_SHARED')==='1'&&isset($GLOBALS['atreyu_db_revision'])){
        $actual=@hash_file('sha256',DATA_FILE);
        if($actual!==$GLOBALS['atreyu_db_revision']||!shared_lease_matches(LIBRARY_BASE,(string)getenv('ATREYU_LEASE'))){ @unlink($tmp); throw new RuntimeException('La biblioteca cambió durante esta operación. Cierra Atreyu y revisa la sincronización antes de volver a guardar.'); }
    }
    if (!rename($tmp, DATA_FILE)) throw new RuntimeException('No se pudo guardar la base de datos.');
    @chmod(DATA_FILE, 0640);
    if(getenv('ATREYU_SHARED')==='1')$GLOBALS['atreyu_db_revision']=hash('sha256',$json);
}

function uid(string $prefix): string {
    return $prefix.'_'.bin2hex(random_bytes(8));
}


function mb_substr_safe(string $text, int $start, int $length): string {
    return function_exists('mb_substr') ? (string)mb_substr($text,$start,$length,'UTF-8') : (string)substr($text,$start,$length);
}

function clean_filename(string $name): string {
    $name = preg_replace('/[\\\\\/:*?"<>|]+/u', '-', trim($name));
    $name = preg_replace('/\s+/u', ' ', (string)$name);
    return $name !== '' ? $name : 'archivo';
}

function slugify(string $value): string {
    $t = function_exists('iconv') ? iconv('UTF-8','ASCII//TRANSLIT//IGNORE',$value) : $value;
    $t = strtolower($t ?: $value);
    $t = preg_replace('/[^a-z0-9]+/','-',$t);
    return trim((string)$t,'-') ?: 'item';
}

function json_response(array $data, int $status=200) {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    exit;
}

function require_auth(): void {
    if (empty($_SESSION['authenticated'])) json_response(['ok'=>false,'error'=>'Sesión no válida.'],401);
}

function csrf_token(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf']=bin2hex(random_bytes(24));
    return $_SESSION['csrf'];
}

function check_csrf(): void {
    $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf'] ?? '');
    if (!$token || !hash_equals((string)($_SESSION['csrf'] ?? ''),(string)$token)) {
        json_response(['ok'=>false,'error'=>'Token CSRF no válido.'],403);
    }
}

function safe_url(?string $url): string {
    $url = trim((string)$url);
    if ($url === '') return '';
    if (!preg_match('#^https?://#i',$url)) $url='https://'.$url;
    return filter_var($url,FILTER_VALIDATE_URL) ? $url : '';
}

function find_record(array $records, string $id): ?array {
    foreach ($records as $r) if (($r['id'] ?? '') === $id) return $r;
    return null;
}
