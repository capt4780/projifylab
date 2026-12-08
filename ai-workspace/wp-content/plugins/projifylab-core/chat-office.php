<?php
if (!defined('ABSPATH')) exit;

/** Bounded read-only OOXML extraction; never executes formulas, macros, or external links. */
final class PLA_Chat_Office {
    const MAX_BYTES=1048576;
    const MAX_XML=1048576;
    const MAX_ENTRIES=512;
    const MAX_TEXT=16000;
    const TYPES=['docx','xlsx','pptx'];
    static function error(){return PLA_Core::err('Tài liệu Office không hợp lệ, được mã hóa, quá giới hạn hoặc hosting thiếu ZIP/XML. Hãy xuất văn bản nhỏ hơn.',422);}
    static function xml(ZipArchive $z,string $name){
        $s=$z->statName($name);
        if(!$s||$s['size']>self::MAX_XML)return self::error();
        $xml=$z->getFromName($name,self::MAX_XML+1);
        if(!is_string($xml)||strlen($xml)!==$s['size']||stripos($xml,'<!DOCTYPE')!==false||stripos($xml,'<!ENTITY')!==false||!mb_check_encoding($xml,'UTF-8')||str_contains($xml,"\0"))return self::error();
        $doc=new DOMDocument();
        if(!@$doc->loadXML($xml,LIBXML_NONET|LIBXML_COMPACT)||$doc->doctype)return self::error();
        return new DOMXPath($doc);
    }
    static function nodes(DOMXPath $x,string $query,?DOMNode $node=null){return $x->query($query,$node);}
    static function text(DOMXPath $x,DOMNode $node,string $query):string {
        $out='';foreach(self::nodes($x,$query,$node) as $t)$out.=$t->textContent;return $out;
    }
    static function natural(array $names,string $pattern):array {
        $names=array_values(array_filter($names,fn($n)=>preg_match($pattern,$n)));
        natsort($names);return array_values($names);
    }
    static function extract(string $bytes,string $format,int $max_text=self::MAX_TEXT){
        if($max_text<1||$max_text>128000)return self::error();
        if(!class_exists('ZipArchive')||!class_exists('DOMDocument')||!in_array($format,self::TYPES,true)||strlen($bytes)>self::MAX_BYTES||!str_starts_with($bytes,"PK\x03\x04"))return self::error();
        $path=tempnam(sys_get_temp_dir(),'pla-office-');if(!$path)return self::error();
        $z=new ZipArchive();$opened=false;
        try{
            if(file_put_contents($path,$bytes)!==strlen($bytes)||$z->open($path,ZipArchive::RDONLY)!==true)return self::error();
            $opened=true;if($z->numFiles>self::MAX_ENTRIES)return self::error();
            $names=[];$total=0;
            for($i=0;$i<$z->numFiles;$i++){
                $s=$z->statIndex($i);if(!$s||$s['size']>4*self::MAX_XML)return self::error();
                $name=$s['name'];$total+=$s['size'];
                if($total>8*self::MAX_XML||isset($names[$name])||str_contains($name,'\\')||str_starts_with($name,'/')||preg_match('~(^|/)\.\.(/|$)~',$name)||!empty($s['encryption_method']))return self::error();
                $names[$name]=true;
                if(preg_match('~(?:vbaProject\.bin|/embeddings/|/activeX/)~i',$name))return self::error();
            }
            if(!isset($names['[Content_Types].xml']))return self::error();
            $ct=self::xml($z,'[Content_Types].xml');if(is_wp_error($ct))return $ct;
            $main=['docx'=>'word/document.xml','xlsx'=>'xl/workbook.xml','pptx'=>'ppt/presentation.xml'][$format];
            $type=['docx'=>'application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml','xlsx'=>'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml','pptx'=>'application/vnd.openxmlformats-officedocument.presentationml.presentation.main+xml'][$format];
            $valid=false;foreach($ct->query('//*[local-name()="Override"]') as $c)if($c->getAttribute('PartName')==='/'.$main&&$c->getAttribute('ContentType')===$type)$valid=true;
            if(!$valid||!isset($names[$main]))return self::error();
            $out='';$append=function(string $line)use(&$out,$max_text){$out.=$line."\n";return strlen($out)<=$max_text;};
            if($format==='docx'){
                $parts=array_merge([$main],self::natural(array_keys($names),'~^word/(header\d+|footer\d+|footnotes|endnotes)\.xml$~'));
                foreach($parts as $part){
                    $x=self::xml($z,$part);if(is_wp_error($x))return $x;
                    if(!$append('['.$part.']'))return self::error();
                    foreach($x->query('//*[local-name()="p"]') as $p){
                        $line=self::text($x,$p,'.//*[local-name()="t"]');
                        if($line!==''&&!$append($line))return self::error();
                    }
                }
            }elseif($format==='xlsx'){
                $strings=[];
                if(isset($names['xl/sharedStrings.xml'])){
                    $x=self::xml($z,'xl/sharedStrings.xml');if(is_wp_error($x))return $x;
                    foreach($x->query('//*[local-name()="si"]') as $si)$strings[]=self::text($x,$si,'.//*[local-name()="t"]');
                }
                $parts=self::natural(array_keys($names),'~^xl/worksheets/sheet\d+\.xml$~');
                if(!$parts)return self::error();
                foreach($parts as $part){
                    $x=self::xml($z,$part);if(is_wp_error($x))return $x;
                    if(!$append('['.$part.']'))return self::error();
                    foreach($x->query('//*[local-name()="sheetData"]/*[local-name()="row"]/*[local-name()="c"]') as $cell){
                        $value=self::text($x,$cell,'./*[local-name()="v"]');$formula=self::text($x,$cell,'./*[local-name()="f"]');
                        if($cell->getAttribute('t')==='s'){
                            if(!ctype_digit($value)||!isset($strings[(int)$value]))return self::error();
                            $value=$strings[(int)$value];
                        }elseif($cell->getAttribute('t')==='inlineStr')$value=self::text($x,$cell,'.//*[local-name()="t"]');
                        if($value===''&&$formula==='')continue;
                        $line=$cell->getAttribute('r').': '.$value.($formula!==''?' [formula: '.$formula.'; cached value only]':'');
                        if(!$append($line))return self::error();
                    }
                }
            }else{
                $parts=self::natural(array_keys($names),'~^ppt/slides/slide\d+\.xml$~');
                if(!$parts)return self::error();
                foreach($parts as $part){
                    $x=self::xml($z,$part);if(is_wp_error($x))return $x;
                    if(!$append('['.$part.']'))return self::error();
                    foreach($x->query('//*[local-name()="p"]') as $p){
                        $line=self::text($x,$p,'.//*[local-name()="t"]');if($line!==''&&!$append($line))return self::error();
                    }
                }
            }
            if(!trim($out)||!mb_check_encoding($out,'UTF-8'))return self::error();
            return $out;
        }catch(Throwable $e){return self::error();}
        finally{if($opened)$z->close();@unlink($path);}
    }
}
