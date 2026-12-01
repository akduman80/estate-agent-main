<?php
namespace App\Services;

/** Module-owned files only; no existing database table or integration settings. */
class ParcelToolStore
{
    public function __construct(private ?string $directory = null) { $this->directory ??= storage_path('app/private/parcel-tools-v2'); }
    public function directory(): string { return $this->directory; }
    public function read(string $name): array
    {
        $path=$this->path($name);if(!is_file($path))return [];
        return json_decode(file_get_contents($path),true,64,JSON_THROW_ON_ERROR);
    }
    public function revision(string $name): string { return hash('sha256',json_encode($this->read($name))); }
    public function update(string $name,callable $change,?string $revision=null): array
    {
        $path=$this->path($name);if(!is_dir($this->directory)&&!mkdir($this->directory,0770,true)&&!is_dir($this->directory))throw new \RuntimeException('Kayıt dizini oluşturulamadı');
        $lock=fopen($path.'.lock','c');if(!$lock||!flock($lock,LOCK_EX))throw new \RuntimeException('Kayıt kilidi alınamadı');
        $temp=null;
        try {
            $current=$this->read($name);
            if($revision!==null&&!hash_equals($revision,hash('sha256',json_encode($current))))throw \Illuminate\Validation\ValidationException::withMessages(['revision'=>'Başka bir yönetici kaydı değiştirdi; sayfayı yenileyin.']);
            $next=$change($current);$temp=tempnam($this->directory,'.save-');
            if(file_put_contents($temp,json_encode($next,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR))===false)throw new \RuntimeException('Kayıt yazılamadı');
            chmod($temp,0660);if(!rename($temp,$path))throw new \RuntimeException('Kayıt tamamlanamadı');return $next;
        } finally { if($temp&&is_file($temp))unlink($temp);flock($lock,LOCK_UN);fclose($lock); }
    }
    private function path(string $name): string { if(!preg_match('/^[a-z0-9-]+$/D',$name))throw new \InvalidArgumentException('Geçersiz kayıt');return $this->directory.'/'.$name.'.json'; }
    public static function normal(string $value): string
    {
        return preg_replace('/\s+(mahallesi|mahalle|mah\.?|köyü|köy)$/u','',mb_strtolower(strtr(trim($value),['İ'=>'i','I'=>'ı']),'UTF-8'));
    }
    public static function regionKey(array $place): string { return hash('sha256',implode('|',array_map(fn($field)=>self::normal($place[$field]),['city','district','neighborhood','category']))); }
    public function regionPrice(array $place): ?array { return $this->read('regions')[self::regionKey($place)]??null; }
}
