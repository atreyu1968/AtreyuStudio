<?php
declare(strict_types=1);

final class SimpleZip {
    private string $data = '';
    private string $central = '';
    private int $count = 0;
    private int $offset = 0;

    private function dosTimeDate(): array {
        $d = getdate();
        $time = (($d['hours'] & 0x1f) << 11) | (($d['minutes'] & 0x3f) << 5) | (($d['seconds'] >> 1) & 0x1f);
        $date = ((($d['year'] - 1980) & 0x7f) << 9) | (($d['mon'] & 0x0f) << 5) | ($d['mday'] & 0x1f);
        return [$time, $date];
    }

    public function add(string $name, string $content, bool $compress=true): void {
        $name = str_replace('\\','/',$name);
        [$time,$date] = $this->dosTimeDate();
        $crc = crc32($content);
        if ($crc < 0) $crc += 4294967296;
        $method = 0;
        $compressed = $content;
        if ($compress && function_exists('gzdeflate') && strlen($content)>20) {
            $tmp = gzdeflate($content, 9);
            if ($tmp !== false && strlen($tmp) < strlen($content)) {
                $compressed = $tmp; $method = 8;
            }
        }
        $cs = strlen($compressed); $us = strlen($content); $nl = strlen($name);
        $local = pack('VvvvvvVVVvv',0x04034b50,20,0,$method,$time,$date,$crc,$cs,$us,$nl,0).$name.$compressed;
        $this->data .= $local;
        $central = pack('VvvvvvvVVVvvvvvVV',0x02014b50,20,20,0,$method,$time,$date,$crc,$cs,$us,$nl,0,0,0,0,0,$this->offset).$name;
        $this->central .= $central;
        $this->offset += strlen($local);
        $this->count++;
    }

    public function bytes(): string {
        $cdOffset = strlen($this->data);
        $cdSize = strlen($this->central);
        $end = pack('VvvvvVVv',0x06054b50,0,0,$this->count,$this->count,$cdSize,$cdOffset,0);
        return $this->data.$this->central.$end;
    }

    public function save(string $path): void {
        if (file_put_contents($path,$this->bytes()) === false) throw new RuntimeException('No se pudo escribir el ZIP/EPUB.');
    }
}
