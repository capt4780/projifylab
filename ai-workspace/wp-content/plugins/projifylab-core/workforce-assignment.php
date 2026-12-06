<?php
if (!defined('ABSPATH')) exit;

/** Local, explanatory role matching; no new provider call or assertion of actual expertise. */
final class PLA_Workforce_Assignment {
    const LIMIT=500;
    static function terms(string $text):array {
        $words=preg_split('/[^\p{L}\p{N}]+/u',mb_strtolower(remove_accents($text)),-1,PREG_SPLIT_NO_EMPTY)?:[];
        $stop=['cho','cua','cac','voi','va','mot','the','and','for','from','with','task','tac','viec','thuc','hien','ket','qua','tao','lam','can','duoc','theo','nhan','vien','bao','cao','du','an','yeu','cau','ke','hoach','ban','nhap','ai','check','review'];
        return array_values(array_unique(array_filter($words,fn($w)=>mb_strlen($w)>=3&&!in_array($w,$stop,true))));
    }
    static function profile(array $a):array {
        $fields=['title'=>[$a['title']??''],'skills'=>$a['data']['skills']??[],'duties'=>$a['data']['duties']??[]];
        $out=[];
        foreach($fields as $k=>$items){
            $strings=array_filter((array)$items,'is_string');
            $out[$k]=self::terms(mb_substr(implode(' ',array_slice($strings,0,40)),0,12000));
            sort($out[$k],SORT_STRING);
        }
        return $out;
    }
    static function workload(int $project):array {
        global $wpdb;$table=PLA_Core::table();
        $rows=$wpdb->get_col($wpdb->prepare("SELECT JSON_EXTRACT(t.payload,'$.raci.R') FROM $table t JOIN $table c ON t.parent=c.id WHERE c.kind='conversation' AND c.state='active' AND c.parent=%d AND t.kind='task' AND JSON_VALID(t.payload) AND JSON_UNQUOTE(JSON_EXTRACT(t.payload,'$.type'))='objective' AND t.state IN ('planned','waiting','queued','running','needs_review','cancelling') ORDER BY t.id DESC LIMIT %d",$project,self::LIMIT+1));
        if(!is_array($rows)||$wpdb->last_error||count($rows)>self::LIMIT)return ['known'=>false,'counts'=>[]];
        $counts=[];
        foreach($rows as $raw){
            $ids=json_decode($raw??'',true);
            if(!is_array($ids)||!array_is_list($ids))return ['known'=>false,'counts'=>[]];
            foreach(array_unique(array_filter($ids,'is_int')) as $id)$counts[$id]=($counts[$id]??0)+1;
        }
        return ['known'=>true,'counts'=>$counts];
    }
    private static function candidates(array $profiles,array $terms,array $load,int $original,int $exclude=0):array {
        $rank=[];
        foreach($profiles as $id=>$p){
            if($id===$exclude)continue;
            $matched=[];$score=0;
            foreach(['title'=>4,'skills'=>3,'duties'=>1] as $field=>$weight)
                foreach(array_intersect($terms,$p[$field]) as $word)if(!isset($matched[$word])){$matched[$word]=$weight;$score+=$weight;}
            $rank[]=['selected'=>$id,'matched'=>array_slice(array_keys($matched),0,12),'score'=>$score,'open'=>$load[$id]??0,'original'=>$original,'changed'=>$id!==$original];
        }
        usort($rank,fn($a,$b)=>($b['score']<=>$a['score'])?:($a['open']<=>$b['open'])?:(($b['selected']===$original)<=>($a['selected']===$original))?:($a['selected']<=>$b['selected']));
        return $rank;
    }
    private static function pick(array $rank,int $original):array {
        if($rank[0]['score']>0)return $rank[0];
        foreach($rank as $r)if($r['selected']===$original)return $r;
        return $rank[0];
    }
    static function assign(array $steps,array $roster,array $load,?array $project=null):array {
        $profiles=[];foreach($roster as $a)$profiles[$a['id']]=self::profile($a);
        $rprofiles=$project?array_filter($profiles,fn($id)=>in_array('R',PLA_Workforce_Policy::roles($project,$id),true),ARRAY_FILTER_USE_KEY):$profiles;
        $vprofiles=$project?array_filter($profiles,fn($id)=>in_array('V',PLA_Workforce_Policy::roles($project,$id),true),ARRAY_FILTER_USE_KEY):$profiles;
        $counts=$load['known']?$load['counts']:[];
        $evidence=['version'=>1,'load_known'=>$load['known'],'steps'=>[],'profiles'=>[]];
        foreach($steps as &$step){
            $terms=array_slice(self::terms($step['title'].' '.$step['instructions']),0,160);
            $old=$step['raci']['R'][0];
            $r=self::pick(self::candidates($rprofiles,$terms,$counts,$old),$old);
            $v=null;
            if($step['critical']){
                $old_v=$step['raci']['V'][0];
                $rank=self::candidates($vprofiles,$terms,$counts,$old_v,$r['selected']);
                if(!$rank){$r=self::pick(self::candidates($rprofiles,$terms,$counts,$old,$old_v),$old);$rank=self::candidates($vprofiles,$terms,$counts,$old_v,$r['selected']);}
                $v=self::pick($rank,$old_v);
                // No specialist fit and old verifier would become executor: preserve
                // original independent allocation rather than invent a qualified reviewer.
                if($v['score']===0&&$old_v===$r['selected']){
                    $r=self::pick(self::candidates($rprofiles,$terms,$counts,$old,$old_v),$old);
                    foreach(self::candidates($vprofiles,$terms,$counts,$old_v,$r['selected']) as $candidate)if($candidate['selected']===$old_v){$v=$candidate;break;}
                }
                $step['raci']['V']=[$v['selected']];
            }
            $step['raci']['R']=[$r['selected']];
            $evidence['steps'][$step['key']]=['R'=>$r,'V'=>$v];
            foreach(array_filter([$r,$v]) as $choice)$evidence['profiles'][$choice['selected']]=PLA_Evolution::hash($profiles[$choice['selected']]);
            if($load['known'])$counts[$r['selected']]=($counts[$r['selected']]??0)+1;
        }
        unset($step);
        return ['steps'=>$steps,'evidence'=>$evidence];
    }
    static function current(array $evidence,array $steps,array $roster):bool {
        if(($evidence['version']??null)!==1||count($evidence['steps']??[])!==count($steps))return false;
        $map=array_column($roster,null,'id');
        foreach($steps as $step){
            $record=$evidence['steps'][$step['key']]??[];
            foreach($step['critical']?['R','V']:['R'] as $role){
                $id=$step['raci'][$role][0]??null;$hash=$evidence['profiles'][$id]??null;
                if(($record[$role]['selected']??null)!==$id||!isset($map[$id])||!is_string($hash)||!hash_equals($hash,PLA_Evolution::hash(self::profile($map[$id]))))return false;
            }
        }
        return true;
    }
}
