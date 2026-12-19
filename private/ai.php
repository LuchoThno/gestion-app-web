<?php
declare(strict_types=1);

function aiRun(string $action, string $question=''): array {
    global $config;
    $binary=(string)($config['ai_binary']??(__DIR__.'/ai/target/release/gestion-ai'));
    if (!is_file($binary) || !is_executable($binary)) throw new RuntimeException('No está instalado el módulo Rust. Compílalo desde private/ai con cargo build --release.');
    if (!function_exists('proc_open')) throw new RuntimeException('El hosting debe permitir proc_open para ejecutar el módulo Rust.');
    $dir=realpath(dataDir()); $database=realpath(dataDir().'/gestion.sqlite');
    if (!$dir || !$database || !str_starts_with($database,$dir.'/')) throw new RuntimeException('No se pudo resolver la base de datos de la empresa activa.');
    $request=[
        'action'=>$action,
        'database'=>$database,
        'upload_dir'=>$dir.'/uploads',
        'index_path'=>$dir.'/ai-index.sqlite',
        'ollama_url'=>(string)($config['ai_ollama_url']??'http://127.0.0.1:11434'),
        'embedding_model'=>(string)($config['ai_embedding_model']??'nomic-embed-text'),
        'chat_model'=>(string)($config['ai_chat_model']??'qwen2.5:3b'),
        'question'=>$question,
        'top_k'=>5,
        'max_tokens'=>512,
    ];
    $pipes=[];
    $process=proc_open([$binary],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,__DIR__);
    if (!is_resource($process)) throw new RuntimeException('No se pudo iniciar el módulo Rust.');
    safeCall('set_time_limit',240);
    fwrite($pipes[0],json_encode($request,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR));
    fclose($pipes[0]);
    $stdout=stream_get_contents($pipes[1]); fclose($pipes[1]);
    $stderr=stream_get_contents($pipes[2]); fclose($pipes[2]);
    $status=proc_close($process);
    $result=json_decode(is_string($stdout)?$stdout:'',true);
    if (!is_array($result) || !($result['ok']??false) || $status!==0) {
        if (is_string($stderr) && trim($stderr)!=='') error_log('Módulo IA Rust: '.substr(trim($stderr),0,1000));
        $detail=is_array($result)?(string)($result['error']??'Respuesta inválida del módulo Rust.'):'No se recibió una respuesta válida del módulo Rust.';
        throw new RuntimeException($detail);
    }
    return $result;
}

function aiPost(string $action): never {
    global $canEdit, $user, $empresaKey;
    try {
        if (in_array($action,['ai_index','ai_verify'],true) && !$canEdit) throw new RuntimeException('Solo administradores y editores pueden actualizar o verificar el índice.');
        $question=post('question');
        $operation=match($action){'ai_index'=>'index','ai_verify'=>'verify',default=>'ask'};
        $result=aiRun($operation,$question);
        $_SESSION['ai_result']=['action'=>$action,'question'=>$question,'result'=>$result,'empresa'=>$empresaKey];
        audit(match($action){'ai_index'=>'Actualización del índice de IA','ai_verify'=>'Verificación del índice de IA',default=>'Consulta a IA'},empresa()['nombre']);
    } catch (RuntimeException $error) {
        $_SESSION['ai_result']=['action'=>$action,'error'=>$error->getMessage(),'empresa'=>$empresaKey];
    }
    go('', ['tab'=>'ai']);
}
