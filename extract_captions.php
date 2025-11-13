<?php

/*
 Esse arquivo deve ser chamado via cron de tempos em tempos
 Pode ser a cada 1 minuto
 No entanto, o processamento só irá acontecer de acordo o tempo definido na variável $execution_interval
 Ele serve para indexar qualquer vídeo que esteja na collection videos_info
*/

use App\CaptionsHandle;
use App\CronsInfo;
use App\Logs;

require_once __DIR__ . "/bootstrap.php";
set_time_limit(180); // 3 minutos
$CaptionHandle = new CaptionsHandle();
$Logs = new Logs();
$CronsInfo = new CronsInfo();
$MySense = new \App\MySense();

if(!$MySense->isHealthOK()){
    $erros = json_encode($MySense->getErrors());
    $Logs->register($erros." - código estopado!", true);
    exit();
}


sleep(2);
$execution_interval = EXECUTION_INTERVAL;
// Verifica se faz mais de X minuto desde a última execução
if($CronsInfo->checkLastExecution('extract_captions', $execution_interval)){
    echo "Faz menos de $execution_interval minuto desde a última execução. Saindo<br>\n";
    exit;
}else{
    $CronsInfo->registerExecution('extract_captions');
    echo "Executando extract_captions.php<br>\n";
}



$total_process = 0; // Inicializa o contador de processamentos
//$max_process_allowed = 5; // Máximo de processos por chamada desse script

$total_external_requests = 0; // Inicializa o contador de requisições http
$max_external_requests_allowed = 1; // Máximo de requisições http no YouTube por chamada desse script


$start_time = time();
$execution_timeout = 45; //  tempo médio de execução em segundos (45 recomendado)
// irá finalizar antes se atingir o número máximo de processamento para legendas do YouTube

/*
 o script abaixo irá ficar em loop até que o tempo de execução tenha superado o tempo
 definido na variável $execution_timeout
 É interessante rodar esse script em intervalos em vez de deixar rodando até terminar o all the processes
 O motivo para isso é:
 Não sobrecarregar o servidor
 Não ter o IP banido pelo YouTube devido a várias requisições em curto espaço de tempo
*/




while ((time() - $start_time) < $execution_timeout) {
    //echo ".";
    echo "Rodada: $total_process <br>\n";
    $total_process++;


    // Obtém id de vídeo que não foi indexado
    // só obtém id de vídeos na base de dados a pelo menos 35 (valor pode ser alterado na constante POST_AFTER_DAYS) dias
    // isso vai evitar que caso o vídeo seja posteriormente cortado pelo canal para remoção da parte de anúncios,
    // o que geralmente acontece no mesmo dia que é postado que aja uma dessincronização com a legenda na base de dados,
    // então é preciso esperar um tempo para indexar
    // Já vi vídeos que durou mais de 15 dias para serem cortados, mas isso foi uma exceção.
    // Esperar 35 dias é mais que suficiente

    ["video_id" => $video_id, "id" => $id] = get_object_vars($CaptionHandle->getNotExtractedVideoID());
    if ($video_id) {
        try {
            // seta como processado antes de processar
            // Isso vai evitar que caso esteja usando crons ou o script seja chamado duas vezes antes do primeiro
            // terminar de ser processado, que aja legendas processada duas vezes
            // deixando duplicação no banco de dados
            if ($CaptionHandle->setAsProcessed($video_id)) {
                $fb_caption_path = __DIR__."/fb_captions/$video_id.txt";
                if(file_exists($fb_caption_path)){
                    echo "Legenda gerada pelo Facebook: $video_id<br>\n";
                    // se houver legenda gerada pelo Facebook, então usa se essa devido ter qualidade melhor (data-base 03/2024)
                    $caption = file_get_contents($fb_caption_path);
                    $status = $CaptionHandle->processFacebookCaption($video_id,  $id, $caption);
                    if($status){
                        echo "FB: video_id: $video_id processado com sucesso<br>\n";
                        if(!$MySense->isHealthOK()){
                            $erros = json_encode($MySense->getErrors());
                            $Logs->register($erros." - código estopado!", true);
                            exit();
                        }
                    }else{
                        $CaptionHandle->setAsFailedProcessing($video_id);
                    }
                }else{
                    // se não pega do YouTube
                    $file_path = __DIR__."/captions_files/$video_id.ttml"; // local onde a legenda pode está
                    if(USE_DISK_CAPTION_IF_AVAILABLE){
                        // usa legenda já em disco
                        if(file_exists($file_path)){
                            echo "Legenda está em disco: $video_id<br>\n";
                            $caption = file_get_contents($file_path);
                        }else{
                            /// Pega as legendas direto do YouTube
                            if($total_external_requests >= $max_external_requests_allowed){
                                echo "O vídeo: $video_id foi pulado para não fazer mais que $total_external_requests requisições http no YouTube<br>\n";
                                $CaptionHandle->setAsNotProcessed($video_id);
                                if($total_process > 25){
                                    // evita ficar rodando por muito tempo quando a maioria das legendas a serem processadas
                                    // não está em disco
                                    break;
                                }
                                echo "Procurando legenda em disco<br>\n";
                                continue;
                            }

                            $total_external_requests++; // precisa fica acima do bloco try catch
                            echo "Pegando legenda do YouTube:: $video_id<br>\n";
                            echo "Total external req: $total_external_requests<br>\n";
                            try {
                                $url = $CaptionHandle->getSubtitleURL($video_id);
                                echo "\n URL $url\n";
                                $caption = $CaptionHandle->httpRequest($url);
                                echo "\nCapt: $caption\n";
                                $CaptionHandle->saveCaptionOnDisk($file_path, $caption);
                            }catch (Exception $e) {
                                $CaptionHandle->setAsFailedProcessing($video_id);
                                continue;
                            }
                        }
                    }else{
                        echo "USE_DISK_CAPTION_IF_AVAILABLE desabilitado, procurando legenda online<br>\n";
                        /// Pega as legendas direto do YouTube
                        if($total_external_requests >= $max_external_requests_allowed){
                            echo "Finalizando devido ter chegado a $total_external_requests requisições http no YouTube<br>\n";
                            break;
                        }
                        echo "Pegando legenda do YouTube: $video_id<br>\n";
                        $total_external_requests++;
                        $url = $CaptionHandle->getSubtitleURL($video_id);
                        $caption = $CaptionHandle->httpRequest($url);
                        $CaptionHandle->saveCaptionOnDisk($file_path, $caption);
                    }

                    $status = $CaptionHandle->processCaption($video_id, $id, $caption);
                    if($status){
                        echo "YT: video_id: $video_id processado com sucesso<br>\n";
                        if(!$MySense->isHealthOK()){
                            $erros = json_encode($MySense->getErrors());
                            $Logs->register($erros." - código estopado!", true);
                            exit();
                        }
                    }else{
                        $CaptionHandle->setAsFailedProcessing($video_id);
                    }
                }
            }else{
                $msg_log = "Erro, não foi possível marcar video como processado - video_id: $video_id";
                $Logs->register($msg_log, true);
            }

        } catch (Exception $e) {
            $Logs->register($e->getMessage(). " - Não foi encontrado legenda para video_id: $video_id");
            echo $e->getMessage();
        }

    } else {
        echo "Nada para ser processado no momento! :)<br>\n";
        break; // evita que caso não tenha novas legendas a serem processadas, que o script continue o loop
    }

    echo "<hr>";

}
