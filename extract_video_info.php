<?php

/*
 * Esse arquivo adiciona id de novos vídeos postados e informações como autor, verbetógrafo/epicon/pesquisador, etc
 * também o número do evento e o tipo de evento(tertúlia/epicentrismo/areópago/etc)
 * As informações serão posteriormente usadas por outro script (extract_captions.php) para adicionar as legendas a base de dados
 *
 * Considerando que a tabela video_info conterá a maioria dos vídeos mais recentes após a primeira execução deste escript.
 * Executá-lo uma ou duas vezes ao dia via cron para adicionar os novos video é mais que suficiente
 *
 */

require __DIR__ . "/bootstrap.php";
set_time_limit(1500); // 25 minutos -
$Database = new \App\Database();
$VideoInfo = new \App\VideoInfo();
$YouTubeApi = new \App\YouTubeApi();
$MySense = new \App\MySense();
$channel = "Tertuliarium"; // Esse script é específico para indexação das informações dos videos no canal Tertuliarium

if(YOUTUBE_CHANNEL_ID !='UCFllSbD0-d6gnhQa1htGnJA'){
    $channel = YOUTUBE_CHANNEL_ID;
}

if ($MySense->hasAnyVideo()) {
    // Se já tem vídeos é porque já foi rodado esse script pelo menos uma vez e a primeira vez extraiu todos os videos
    $max_video_extract = 50; // Então 50 videos por chamada para as chamadas subsequentes é o ideal
    // Esse script pode ser executado a cada uma vez por dia via cron se desejar continuar a indexar novos videos
    // As legendas, no entanto, só serão executados quando o script extract_captions.php for executado (leia instruções no próprio arquivos)

    echo "Extraindo lista dos últimos $max_video_extract de videos do canal $channel <br>\n";
} else {
    $max_video_extract = 100000;
    // Na primeira extração pode usar um número grande aqui como 100000 (cem mil) isso vai popular
    // tabela video_info com lista de todos os vídeos do canal
    // depois o ideal é deixar um número menor como (50) para evitar várias requisições desnecessárias
    // Onde pode haver via cron 1 ou duas chamadas a esse script por dia
    echo "Primeira vez rodando este script, pode levar alguns minutos (aproximadamente 7 minutos)<br>\n";
    echo "Favor não interromper o script <br>\n";
}

$list_video = $YouTubeApi->listVideosFromChannel(YOUTUBE_CHANNEL_ID, $max_video_extract);

if(YOUTUBE_CHANNEL_ID == "UCFllSbD0-d6gnhQa1htGnJA"){
    $verbetes_info_js = $VideoInfo->getJsBanco();
}
foreach ($list_video as $video_info) {

    $video_id = $video_info->video_id ?? '';
    if ($VideoInfo->hasVideoAlready($video_id)) {
        echo "O video_id $video_id já está na base de dados<br>";
        continue;
        // vídeo já foi adicionado
    }
    $publishedAt = $video_info->publishedAt ?? '';
    $title = $video_info->title ?? '';
    if (strlen($title) == 0) {
        echo "Título para $video_id está vazio<br>";
        continue;
    }
    $author = 'Não identificado'; // definição inicial
    $description = $video_info->description ?? '';
    $url = "https://www.youtube.com/watch?v={$video_id}";

    if(YOUTUBE_CHANNEL_ID == "UCFllSbD0-d6gnhQa1htGnJA"){
        $event_type = $VideoInfo->detectEvent($title);
        $event_num = $VideoInfo->numberEvent($title);
        if ($event_type == "Tertúlia") {
            // só deve adicionar a base de dados se tiver identificado o a autor/verbetógrafo
            $author = $VideoInfo->getVerbetografoName($event_num, $verbetes_info_js);
            if ($author == '') {
                echo "\nTetúlia $title ainda parece não está Encyclossapiens (via dados_verbetes/bancodedados.js) e não será indexada por enquanto<br>\n";
                // provavelmente o verbete foi defendido, mas ainda sem atualização na Encyclosapiens
                continue;
            }
        } elseif ($event_type == "Epicentrismo em Debate") {
            //$html = $VideoInfo->getHTML($url);
            $author = $VideoInfo->researchName($description);
            if ($author == '') {
                $author = 'Não identificado';
            }
        } elseif ($event_type == "Tertúlia Matinal") {
            // $html = $VideoInfo->getHTML($url);
            $author = $VideoInfo->researchName($description);
            if ($author == '') {
                $author = 'Não identificado';
            }
        } else {
            $author = 'Não identificado';
            // se chegou aqui pode ser outros/areópago/congraçamento/círculo mentalsomático
            // esses outros eventos não têm como determinar o author de forma precisa
            if ($event_type == "Outros") {
                $event_num = 0; // melhor por zero, evita erros
                // geralmente recortes
                if (preg_match("/Waldo Vieira/i", $title)) {
                    $author = "W. V. - Waldo Vieira";
                }
            }
        }
    }else{
        $event_num = 0;
        $event_type = 'general';
    }
    $VideoInfo->addInfo($title, $author, $event_type, $video_id, $event_num, $publishedAt, $channel);

}
