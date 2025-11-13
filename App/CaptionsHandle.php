<?php

namespace App;

use Exception;


class CaptionsHandle {
    /**
     * Instância da classe Database.
     * @var Database
     */

    private Database $Database;
    private Logs $Logs;
    private MySense $MySense;

    private array $orto_lex;
    private HttpRequest $HttpRequest;


    public function __construct() {
        $this->MySense = new MySense();
        $this->Database = new Database();
        $this->Logs = new Logs();
        $this->HttpRequest = new \App\HttpRequest();
        if(DO_YT_LOGIN){
            $this->HttpRequest->setCookie();
        }
        $this->HttpRequest->setUserAgent(USER_AGENT);
    }

    /**
     * Obtém o ID de vídeos cuja legenda ainda não foi extraída e cuja informações(video_id, title, etc) foram postadas
     * em video_info a pelo menos POST_AFTER_DAYS dias no mínimo
     * @return object Retorna um array com o ID do vídeo não extraído e o ID da tabela que será usado como foreign key
     */
    public function getNotExtractedVideoID(int $posted_after_days = POST_AFTER_DAYS): object {
        return $this->MySense->getNotExtractedVideoID($posted_after_days);
    }



    /**
     * Obtém URL da legenda relacionada ao vídeo
     * Será dessa URL que a legenda será extraída.
     * @param string $video_id ID do vídeo do qual se deseja obter a URL da legenda
     * @return string
     * @throws Exception Exceção vinda httpRequest
     */
    public function getSubtitleURL(string $video_id): string
    {
        $video_url = "https://www.youtube.com/watch?v={$video_id}";

        $yt_login = '';
        if(DO_YT_LOGIN){
            $yt_login = "--cookies ".YOUTUBE_COOKIE_FILE_PATH;
        }

        $cmd = 'yt-dlp '.$yt_login.' --quiet --no-warnings --skip-download --print "%(automatic_captions.pt.0.url)s" ' . escapeshellarg($video_url);
        exec($cmd, $output, $returnCode);
        if ($returnCode === 0 && !empty($output)) {
            $sub_url = implode("\n", $output);
            $sub_url = trim(str_replace("&fmt=","&noarg=", $sub_url));
            if(preg_match("/^https:\/\/www\.youtube\.com\/api\/timedtext/", $sub_url)) {
                return $sub_url;
            }else{
               // echo $sub_url;
             $error_msg = "Bad URL format for: $video_id";
            }
        } else {
            $error_msg = "Got no subtitle for: $video_id";
        }

       $this->Logs->register($error_msg);
        echo $error_msg;
        return '';
    }


    /**
     * Devido mudanças no YouTube isso não funciona mais.
     * Obtém URL da legenda relacionada ao vídeo
     * Será dessa URL que a legenda será extraída.
     * @param string $video_id ID do vídeo do qual se deseja obter a URL da legenda
     * @return string
     * @throws Exception Exceção vinda httpRequest
     */
    public function OLDgetSubtitleURL(string $video_id): string {
        $video_url = "https://www.youtube.com/watch?v={$video_id}";
        $cnt = $this->httpRequest($video_url);
        preg_match("/{\"captionTracks\":\[{\"baseUrl\":\"(.*?)\"/S", $cnt, $match);
        if (!empty($match[1])) {
            $caption_url = trim($match[1]);
            if(preg_match("/^\/api/", $caption_url)){
                // Pode ser que venha sem https://www.youtube.com no início
                $caption_url = "https://www.youtube.com{$caption_url}";
            }
            return json_decode('"' . $caption_url . '"');  // important
        }
        $error_msg = "Got no subtitle for: $video_id";
        if(str_contains($cnt, "LOGIN_REQUIRED")){
            $error_msg = "Got no subtitle for: $video_id - reason: LOGIN_REQUIRED";
        }
        $this->Logs->register($error_msg);
        echo $error_msg;
        return '';
    }


    /**
     * Faz uma requisição HTTP para a URL fornecida e retorna o conteúdo
     * @param string $url
     * @return string
     * @throws Exception caso a URL seja inválida
     */
    public function httpRequest(string $url): string {
        if (filter_var($url, FILTER_VALIDATE_URL)) {
            return $this->HttpRequest->get($url)->body;
        }

        throw new Exception("BAD URL: $url");
    }


    /**
     * Verifica se o ID do vídeo passado é válido
     * @param string $video_id string que será analisada
     * @return string retorna o ID do vídeo caso seja válido, ou uma string vázia ('') caso contrário
     */
    public function validVideoID(string $video_id): string {
        $validVideoID = filter_var($video_id, FILTER_VALIDATE_REGEXP, [
            'options' => [
                'regexp' => '/^[a-zA-Z0-9_-]{11}$/'
            ]
        ]);
        return $validVideoID ?: '';

    }


    /**
     * Recebe a legenda via parâmetro ou pega via arquivo
     * Quebra a legenda em partes (chunks) e envia para a base de dados
     * @param string $video_id id do vídeo relacionada a legenda
     * @param int $fkey id da tabela video_info que servirá como foreign key
     * @param string $raw_caption a legenda ainda não processada no formato ttml do YouTube
     * @param int $lengthLimit o tamanho médio de caracteres que cada chunk da legenda deve ter (apenas aproximação)
     **/
    public function processCaption(string $video_id, int $fkey, string $raw_caption, int $lengthLimit = CHUNK_LENGTH): bool {

        $legendaInputs = [];
        /// quebra a legenda em partes menores e posta na base de dados
        preg_match_all("/<text .*?>(.*?)<\/text>/", $raw_caption, $matches);
        if (!empty($matches[0])) {
            $total_paragraph = count($matches[0]);
            $big_phrase = '';
            $currentTime = '';
            $idx = 0;
           // echo "Total de parágrafos: $total_paragraph<br>";
            foreach ($matches[0] as $paragraph) {
                $idx++;
                preg_match("/start=\"(.*?)\"/", $paragraph, $beginMatch);
                if (isset($beginMatch[1])) {
                    $begin = $beginMatch[1];
                    if (strlen($big_phrase) == 0) {
                        $currentTime = $begin;
                        $horas = gmdate('H', $currentTime);
                        $minutos = gmdate('i', $currentTime);
                        $segundos = gmdate('s', $currentTime);
                        $milissegundos = round(($currentTime - floor($currentTime)) * 1000);
                        $currentTime = sprintf("%02d:%02d:%02d.%03d", $horas, $minutos, $segundos, $milissegundos);
                    }
                    preg_match("/>(.*?)<\/text>/", $paragraph, $textMatch);
                    if (!empty($textMatch[1])) {
                        $text = $textMatch[1];
                        if (strlen($big_phrase) >= $lengthLimit) {
                            $big_phrase .= " " . trim($text);
                            $big_phrase = str_replace("<", " <", $big_phrase);

                            $big_phrase = html_entity_decode($big_phrase); // &quot vira "
                            $big_phrase = strip_tags($big_phrase);
                            $big_phrase = trim($big_phrase);
                            $big_phrase = $this->ortoCaption($big_phrase);

                            $legendaInputs[] = [
                                "sub" => $big_phrase,
                                "ts" => $currentTime,
                                "video_info_id" => (string) $fkey
                            ];
                            $big_phrase = '';

                        } else {
                            $big_phrase .= " " . trim($text);
                            $big_phrase = str_replace("<", " <", $big_phrase);/* put space between words before strip_tags remove tags
                             to no happens things like in that phrase "uma<br />vida"  became: "umavida", but instead "uma vida" */
                            $big_phrase = html_entity_decode($big_phrase); // &quot become " and others
                            $big_phrase = strip_tags($big_phrase);
                            $big_phrase = trim($big_phrase);
                            if ($idx == $total_paragraph) {
                                //echo "Last<br>";
                                $big_phrase = $this->ortoCaption($big_phrase);
                                if(strlen($big_phrase) > 45){
                                    // Se a última frase for muito pequena irá descartar
                                    // Typesense parece dar muito valor para frases curtas
                                    // O que acaba sendo ruim
                                    $legendaInputs[] = [
                                        "sub" => $big_phrase,
                                        "ts" => $currentTime,
                                        "video_info_id" => (string) $fkey
                                    ];
                                }

                            }
                        }
                    } else {
                        echo "Esse paragráfo ($idx) não possui texto: {$video_id} <br>\n";
                    }
                } else {
                    echo "Não foi encontrado o tempo de início desse paragráfo ($idx) de video_id {$video_id} <br>\n";
                }
            }
            if(!empty($legendaInputs)){
                if($this->MySense->addSubtitleSnippet($legendaInputs, true)){
                    return true;
                }else{
                    $error_text = json_encode($this->MySense->getErrors());
                    $this->Logs->register("Erro ao inserir legenda para video_id: {$video_id}. Error: $error_text", true);
                    return false;
                }
            }
        } else {
            $this->Logs->register("youtube_caption - A expressão regular não encontrou dados para {$video_id}", true);
            return false;
        }
        return true;
    }


    /**
     * Essa function vai buscar por erros conhecidos nas transcrições, fazer as devidas correções
     * e retornar o texto corrigido ou o mesmo texto caso não tenha encontrado erros.
     * @param string $original_text o texto que será corrigido
     * @return string o texto corrigido
     **/
    public function ortoCaption(string $original_text): string {
        $text = " $original_text ";
        $remove = ['[música]','[Música]','[music]','[musica]','[Musica]','[Aplausos]','[aplausos]'];
        $text = str_replace($remove, '', $text);
        $corrections = $this->getOrtoLex();
        if ($corrections) {
            foreach ($corrections as $item) {
                $correct_word = trim($item->correct_word);
                $wrong_word = trim($item->wrong_word);
                // echo "[$correct_word]<br>";
                /// extremamente importante por espaço
                $pre = $text;
                $text = preg_replace("/\b$wrong_word\b/iu",  "$correct_word", $text);
                if (preg_last_error_msg() != 'No error') {
                    echo "Erro na regex<br>";
                    // isso não deve ser necessário, mesmo assim...
                    $this->Logs->register("Regex erro em  ortoCaption() {$wrong_word} -> $correct_word");
                    $text = $pre;
                }
            }
            return trim($text);
        }else{
            exit("OrtoCaption não retornou dados.");
        }

    }



    /**
     * Atualiza a tabela video_info com status_code 1 significado já processado
     * Mesmo que aja algum erro na extração de legenda será marcado como já processado
     * E não haverá nova tentativa de extração
     * @param string $video_id ID do vídeo que teve a legenda extraída
     * @return bool
     **/
    public function setAsProcessed(string $video_id): bool {
        $new_data = [
            'status_code' => 1
        ];
        return $this->MySense->updateVideoInfoByVideoID($new_data, $video_id);
    }

    /**
     * Marca video como não processado e incrementa o contador de tentativas de processamento
     * @param string $video_id ID do vídeo que não foi processado
     *
    **/
    public function setAsFailedProcessing(string $video_id):bool
    {

        $this->Logs->register("Falha ao processar $video_id", true);
        $data = $this->MySense->getInfoByVideoID($video_id);
        $attempts = $data['attempts'] ?? 0;
        $attempts++;
        $new_data = [
            "status_code" => 0,
            "attempts" => $attempts
        ];
        return $this->MySense->updateVideoInfoByVideoID($new_data, $video_id);
    }

    public function setAsNotProcessed(string $video_id):bool
    {

        $new_data = [
            "status_code" => 0
        ];
        return $this->MySense->updateVideoInfoByVideoID($new_data, $video_id);
    }




    public function saveCaptionOnDisk($file_path, $caption): false|int {
        $status = file_put_contents($file_path, $caption);
        if ($status === false) {
            $this->Logs->register("Erro ao salvar legenda: {$file_path}");
        }
        return $status;
    }



    /**
     * Faz o processamento das legendas já em disco extraídas do Facebook
     * Essas legendas têm uma qualidade melhor que as do YouTube (data-base: 03/2024)
     * @param  string $video_id ID do video que terá a legenda processada
     * @param int $fkey ID da tabela video_info que servirá como foreign key
     * @param  string $raw_caption a legenda a ser processada
     * @param int $lengthLimit O limite de caracteres que cada chunk pode ter (default: 160)
     * @return bool
    **/
    public function processFacebookCaption(string $video_id, int $fkey, string $raw_caption, int $lengthLimit = CHUNK_LENGTH): bool {

        $fkey = (string) $fkey;
        $documents = [];
        $raw_caption .= "\n1"; // \n8 faz com que a regex pega a última linha
        preg_match_all("/\d{2}:\d{2}:\d{2},\d{3} --> \d{2}:\d{2}:\d{2},\d{3}(.*?)[\r\n]\d+/s", $raw_caption, $matches);
        if (!empty($matches[0])) {
            $matrix = $matches[0];
        } else {
            $this->Logs->register("ProcessFacebookCaption - Regex não deu match, legenda não processada - video_id: $video_id");
            return false;
        }

        $subtitle_set = '';
        $subtitle_set_time = null;
        $idx = 0;
        foreach ($matrix as $item):
            preg_match("/\d{2}:\d{2}:\d{2},\d{3}/", $item, $matchTime);
            if (!empty($matchTime[0])) {
                $time = str_replace(",", ".", $matchTime[0]);
            } else {
                $this->Logs->register("ProcessFacebookCaption - Regex não obteve o tempo da legenda, toda a legenda ou parte dele não foi indexada video_id $video_id");
               return false;
            }
            $caption_part = preg_replace("/\d{2}:\d{2}:\d{2},\d{3} --> \d{2}:\d{2}:\d{2},\d{3}/", "", $item);
            $caption_part = trim($caption_part);
            $caption_part = preg_replace("/(\d+$)|(\d+\s+$)/", "", $caption_part); // remove numbers on the end of the string
            // ^this is because on the end of the line always have the number os the queue captions
            $caption_part = strip_tags($caption_part);
            $caption_part = preg_replace("/\r\n+/", " ", $caption_part);
            $caption_part = preg_replace("/\r+/", " ", $caption_part);
            $caption_part = preg_replace("/\n+/", " ", $caption_part);
            $caption_part = preg_replace("/\s+/", " ", $caption_part);
            $subtitle_set .= " $caption_part";
            if ($subtitle_set_time === null) {
                $subtitle_set_time = $time;
            }
            if (strlen($subtitle_set) >= $lengthLimit) {
                $idx++;
                $subtitle_set = trim($subtitle_set);
                $subtitle_set = $this->ortoCaption($subtitle_set);
                $documents[] = ['sub' => $subtitle_set,'ts' => $subtitle_set_time, 'video_info_id' => $fkey];

                $subtitle_set = ''; // reset
                $subtitle_set_time = null; // reset
            }
        endforeach; // endforeach :)

        if (strlen($subtitle_set) < $lengthLimit AND strlen($subtitle_set) > 44) {
            // $subtitle_set precisa ter mais de 44 char devido Typesense dar muito valor
            // a strings curta na base, isso acaba sendo ruim, por isso se for a última frase ele terá que ter no mínimo 44 chat
            // do contrário dispensa a inserção
            $idx++;
            $subtitle_set = trim($subtitle_set);
            $subtitle_set = $this->ortoCaption($subtitle_set);
            $documents[] = ['sub' => $subtitle_set,'ts' => $subtitle_set_time ,'video_info_id' => $fkey];
        }
        if($this->MySense->addSubtitleSnippet($documents, true)){
            return true;
        }
        return false;
    }


    /**
     * Obtém lista de palavras conhecidas por ser transcritas de forma errada e a alternativa correta
     * @return array|false Retorna array com a lista das palavras ou false caso não encontre dados na tabela corrections
    **/
    private function getOrtoLex():array|false{
        if(!empty($this->orto_lex)){
            return $this->orto_lex;
        }
        $sql = "SELECT wrong_word, correct_word FROM corrections";
        $this->orto_lex = $this->Database->select($sql, [])->fetchAll();
        if(empty($this->orto_lex)){
           return false;
        }
        return $this->orto_lex;

    }

}
