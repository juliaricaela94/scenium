<?php
function scenium_ai_sections(): array {
    return ['booking_trends'=>'Booking trends','equipment_preparation'=>'Equipment preparation',
        'payment_status'=>'Payment status','suggested_actions'=>'Suggested actions','limitations'=>'Data limitations'];
}
function scenium_ai_validate(array $value): array {
    $clean=[];
    foreach(scenium_ai_sections() as $key=>$label) {
        if(!isset($value[$key]) || !is_string($value[$key]) || trim($value[$key])==='' || strlen($value[$key])>7000)
            throw new RuntimeException('The AI returned an incomplete report. Please try again later.');
        $clean[$key]=trim($value[$key]);
    }
    return $clean;
}
function scenium_ai_model(): string {
    $model=getenv('GEMINI_MODEL') ?: 'gemini-2.5-flash-lite';
    if(!preg_match('/\Agemini-[a-zA-Z0-9._-]+\z/',$model)) throw new RuntimeException('The configured Gemini model name is invalid.');
    return $model;
}
function scenium_ai_call(array $payload, string $model): array {
    $key=trim(getenv('GEMINI_API_KEY') ?: '');
    if($key==='') throw new RuntimeException('AI is not configured. Add GEMINI_API_KEY in Render and redeploy.');
    if(!function_exists('curl_init')) throw new RuntimeException('The server needs PHP cURL. Deploy the included Dockerfile.');
    $properties=[];
    foreach(scenium_ai_sections() as $name=>$label) $properties[$name]=['type'=>'STRING'];
    $body=[
        'systemInstruction'=>['parts'=>[['text'=>
            'You are a cautious operations reporting assistant for Scenium, an event equipment rental company. '
            .'Analyze only the supplied calculated aggregates. Never invent bookings, prices, revenue, causes, forecasts, percentages, or staff performance. '
            .'Use simple English, each section 2-4 short sentences, maximum 500 words total. '
            .'Separate observed facts from suggestions. Cite exact supplied counts when helpful. '
            .'Use Equipment N labels exactly; do not guess names. Do not infer simultaneous shortages from cumulative requests. '
            .'Current equipment and next-30-day requests are distinct from selected-year history. '
            .'Payment figures are counts, not revenue; only secretary-verified payments count. Secretary handles quotations and payment verification; owner reads statuses. '
            .'Warn that partial months/years and missing records limit comparisons. No recurring season or prediction from one year. '
            .'With no historical bookings, explicitly say booking trends cannot be established, while discussing available current stock and payment counts. '
            .'Provide plain text fields without HTML or Markdown formatting. Never claim to execute actions or change records.'
        ]]],
        'contents'=>[['role'=>'user','parts'=>[['text'=>json_encode($payload,JSON_THROW_ON_ERROR)]]]],
        'generationConfig'=>['temperature'=>0.2,'maxOutputTokens'=>2200,'responseMimeType'=>'application/json',
            'responseSchema'=>['type'=>'OBJECT','properties'=>$properties,'required'=>array_keys($properties)]],
    ];
    $ch=curl_init('https://generativelanguage.googleapis.com/v1beta/models/'.$model.':generateContent');
    $raw='';
    curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_HTTPHEADER=>['Content-Type: application/json','x-goog-api-key: '.$key],
        CURLOPT_POSTFIELDS=>json_encode($body,JSON_THROW_ON_ERROR),CURLOPT_CONNECTTIMEOUT=>10,CURLOPT_TIMEOUT=>45,
        CURLOPT_FOLLOWLOCATION=>false,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,
        CURLOPT_WRITEFUNCTION=>static function($ch,string $part) use (&$raw): int {
            if(strlen($raw)+strlen($part)>262144) return 0; $raw.=$part; return strlen($part);
        }]);
    $ok=curl_exec($ch); $code=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE); curl_close($ch);
    if($ok===false) throw new RuntimeException('Gemini could not be reached or timed out. Your database report is still available.');
    if($code===429) throw new RuntimeException('Gemini quota is currently unavailable or exhausted. Check your free-tier quota in AI Studio and try later.');
    if($code===401 || $code===403) throw new RuntimeException('Gemini denied access. Check the key and free-tier project eligibility in AI Studio.');
    if($code===404) throw new RuntimeException('The configured model is unavailable. Set GEMINI_MODEL in Render to a text model available to your project.');
    if($code!==200) throw new RuntimeException('Gemini could not generate the report (HTTP '.$code.'). Please try later.');
    $response=json_decode($raw,true,64,JSON_THROW_ON_ERROR);
    $candidate=$response['candidates'][0] ?? [];
    if(($candidate['finishReason'] ?? '')!=='STOP') throw new RuntimeException('Gemini did not return a complete report. Please try later.');
    $text='';
    foreach(($candidate['content']['parts'] ?? []) as $part) if(empty($part['thought']) && isset($part['text'])) $text.=$part['text'];
    $result=json_decode($text,true,32,JSON_THROW_ON_ERROR);
    if(!is_array($result)) throw new RuntimeException('Gemini returned an invalid report. Please try later.');
    return scenium_ai_validate($result);
}
// Private instance-local cache. Never inside Apache's web root; never contains the API key.
function scenium_ai_generate(array $payload): array {
    $model=scenium_ai_model();
    $dir=sys_get_temp_dir().'/scenium-ai-reports-v1';
    if(!is_dir($dir) && !mkdir($dir,0700,true) && !is_dir($dir)) throw new RuntimeException('Unable to prepare the report cache.');
    $lock=fopen($dir.'/generation.lock','c');
    if(!$lock) throw new RuntimeException('Unable to prepare the report lock.');
    if(!flock($lock,LOCK_EX|LOCK_NB)) { fclose($lock); throw new RuntimeException('Another report is being generated. Please try again in a minute.'); }
    try {
        $hash=hash('sha256','v1|'.$model.'|'.json_encode($payload,JSON_THROW_ON_ERROR));
        $path=$dir.'/'.$hash.'.json';
        if(is_file($path)) {
            $saved=json_decode((string)file_get_contents($path),true);
            if(is_array($saved) && ($saved['created_at']??0)>time()-3600) {
                $saved['sections']=scenium_ai_validate($saved['sections']??[]);
                $saved['cached']=true; return $saved;
            }
        }
        $quotaPath=$dir.'/quota.json';
        $quota=is_file($quotaPath)?json_decode((string)file_get_contents($quotaPath),true):[];
        if(!is_array($quota) || ($quota['day']??'')!==date('Y-m-d')) $quota=['day'=>date('Y-m-d'),'count'=>0,'last'=>0];
        if(time()-(int)($quota['last']??0)<60) throw new RuntimeException('Please wait one minute between new AI reports.');
        if((int)($quota['count']??0)>=20) throw new RuntimeException('This server has reached its daily limit of 20 AI attempts. Try tomorrow; regular reports remain available.');
        $quota['count']++; $quota['last']=time();
        if(file_put_contents($quotaPath,json_encode($quota),LOCK_EX)===false) throw new RuntimeException('Unable to save the report usage counter.');
        $sections=scenium_ai_call($payload,$model);
        $saved=['sections'=>$sections,'created_at'=>time(),'model'=>$model,'cached'=>false,'payload'=>$payload];
        if(file_put_contents($path,json_encode($saved,JSON_THROW_ON_ERROR),LOCK_EX)===false) throw new RuntimeException('The report could not be saved. Please try later.');
        foreach(glob($dir.'/*.json') ?: [] as $old) if(basename($old)!=='quota.json' && filemtime($old)<time()-86400) unlink($old);
        return $saved;
    } finally { flock($lock,LOCK_UN); fclose($lock); }
}
