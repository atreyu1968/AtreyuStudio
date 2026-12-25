<?php
declare(strict_types=1);
$root=realpath($argv[1]);$out=$argv[2];$data=$argv[3];putenv('ATREYU_DIR='.$data);
require $root.'/EpubBuilder.php';require $root.'/PrintInteriorBuilder.php';
$raw="# El expediente ficticio\n\n**Autor de prueba**\n\n";
for($i=1;$i<=8;$i++){
  $raw.="## Capítulo ".$i."\n\n";
  for($j=0;$j<22;$j++)$raw.="El personaje revisó la documentación y las fotografías con extraordinaria minuciosidad. La conversación permaneció en el recuerdo de Inés; el relicario de ámbar estaba sobre su escritorio. Aquella tarde, Alejandro observó la plaza desde una ventana y después reanudó la correspondencia.\n\n";
}
$book=MarkdownBook::parse($raw,'es');$pub=['name'=>'Atreyu','copyright_holder'=>'Autor de prueba','logo'=>'assets/atreyu-logo.png','texts'=>default_end_texts()];
$opts=['title'=>'El expediente ficticio','author'=>'Autor de prueba','language'=>'es','year'=>2026,'legal_notice_mode'=>'fiction'];
foreach(['kdp','final'] as $mode){$b=new EpubBuilder($book,$pub,$opts+['mode'=>$mode,'cover_path'=>$root.'/assets/atreyu-logo.png']);$r=$b->build($out.'/'.$mode.'.epub');if(!$r['report']['ok']||$r['sections']!==8)throw new RuntimeException('EPUB invalid');echo "PASS $mode EPUB with eight chapters\n";}
$pdf=(new PrintInteriorBuilder($book,$pub,$opts+['alignment'=>'justify','hyphenation'=>true,'max_hyphens'=>2,'widows'=>true]))->build($out.'/interior.pdf');
file_put_contents($out.'/report.json',json_encode($pdf,JSON_PRETTY_PRINT));
echo 'PASS PDF generated; actual pages '.$pdf['page_count']."\n";
require_once $root.'/KindleExport.php';
$original=hash_file('sha256',$out.'/kdp.epub');
copy($out.'/kdp.epub',$out.'/converted.epub');
kindle_cover($out.'/converted.epub',$root.'/assets/atreyu-logo.png');
if ($original!==hash_file('sha256',$out.'/kdp.epub')) throw new RuntimeException('Original changed');
if (getenv('TEST_CALIBRE')) kindle_azw3($out.'/converted.epub',$out.'/converted.azw3');
