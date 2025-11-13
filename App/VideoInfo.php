<?php
namespace App;
use DateTime;
class VideoInfo
{
    private Database $Database;
    private Logs $Logs;
    private MySense $MySense;

    public function __construct()
    {
        $this->Database = new Database();
        $this->Logs = new Logs();
        $this->MySense = new MySense();
    }


    /**
     * Obtém informações sobre os verbetes defendidos, como número da Tertúlia e nome do verbetógrafo.
    **/
    public function getJsBanco()
    {
        $url = "https://encyclossapiens.space/buscaverbete/bancodedados.js";
        $file_path = __DIR__ . "/../dados_verbetes/bancodedados.js";
        if(!is_writable($file_path)) {
            $log_msg = "Você precisa dar permissão de escrita para o arquivo $file_path";
            $this->Logs->register($log_msg);
            exit($log_msg);
        }
        $local_cnt = file_get_contents($file_path);
        preg_match("/\[__(.*?)__]/", $local_cnt, $match);
        $date = $match[1] ?? '';
        $today = date("d-m-Y");
        if ($date == $today) {
            $cnt = $local_cnt;
        } else {
            $cnt = file_get_contents($url);
            if (preg_match("/var\s+global_data/", $cnt)) {
                $cnt_with_date = "var date = \"[__{$today}__]\";\n$cnt";
                file_put_contents($file_path, $cnt_with_date);
            } else {
                $cnt = $local_cnt;
                $log_msg = "\nPadrão do arquivo bancodedados.js parece ter mudado. Necessário revisão de formato de {$url}\n";
                $this->Logs->register($log_msg);
            }
        }
        return $cnt;
    }


    public function getVerbetografoName($tertulia_num, $verbetes_info_js)
    {
        $arr = explode("\n", $verbetes_info_js);
        $line = 0;
        $totalDeLinhas = count($arr) - 2;
        foreach ($arr as $item) {
            $line++;
            if ($line < 4 or $line > $totalDeLinhas) {
                // pula linhas que não tem os dados desejados
                // no caso é 4 devido à data adicionada e outras 3 linhas iniciais
                continue;
            }
            $data = explode(',', $item);
            //$title = str_replace(['[', '"'], '', trim($data[0]));
            $verbetografo = str_replace('"', "", trim($data[3]));
            $numeroVerbete = trim($data[4]);
            if ($numeroVerbete == $tertulia_num) {
                $verbetografo = preg_replace("/[\x{00A0}\x{200B}-\x{200D}\x{FEFF}]/u", "", $verbetografo);
                // ^^ remove alguns caracteres especiais invisíveis
                $verbetografo = preg_replace("/\s+/"," ", $verbetografo); // remove múltiplos espaços caso aja
                $verbetografo = strip_tags($verbetografo);
                $verbetografo = trim($verbetografo);
                return $verbetografo;
            }

        }
        return "";
    }


    public function getYoutubeTitle($html)
    {
        preg_match("/<title>(.*?)<\/title>/i", $html, $match);
        $title = $match[1] ?? '';
        $title = substr($title, 0, strrpos($title, "- YouTube"));
        $title = trim($title);
        return $title;
    }

    public function detectEvent($title)
    {

        $tertulia_pattern = "/Tert(ú|u)lia/i";
        $tertulia_matinal = "/Tert(ú|u)lia\s+Matinal/i";
        $circulo_pattern = "/C(í|i)rculo\s+Mentalsom(á|a)tico/i";
        $epicentrismo = "/Epicentrismo\s+em\s+Debate/i";
        $areopago_pattern = "/Are(ó|o)pago/i";
        $congracamento_pattern = "/Congra(ç|c)amento/i";
        $event_type = "Outros"; // no plural
        if ($this->isMatch($tertulia_matinal, $title)) {
            // precisa ser antes de tertúlia
            $event_type = "Tertúlia Matinal";
        } elseif ($this->isMatch($circulo_pattern, $title)) {
            $event_type = "Círculo Mentalsomático";
        } elseif ($this->isMatch($epicentrismo, $title)) {
            $event_type = "Epicentrismo em Debate";
        } elseif ($this->isMatch($areopago_pattern, $title)) {
            $event_type = "Areópago Conscienciológico";
        } elseif ($this->isMatch($congracamento_pattern, $title)) {
            $event_type = "Congraçamento";
        } elseif ($this->isMatch($tertulia_pattern, $title)) {
            $event_type = "Tertúlia";
        }
        return $event_type;
    }

    public function numberEvent($title): int
    {
        preg_match("/[0-9]+/", $title, $match);
        $number = $match[0] ?? 0;
        return (int)$number;
    }


    /**
     * Usa regex para encontrar o nome do pesquisador/epicon
     **/
    public function researchName(string $description)
    {
        //  preg_match("/shortDescription\":\"(.*?)?(Pesquisador|Epicon)(a)?(es)?(as)?(\(a\))?(\s+)?(:|\-)(?P<nome>.*?)\\\\n/i", $html, $match);
        // se não conseguir pegar pelo html
        //$description .= "#end";
        preg_match("/(Pesquisador|Epicon)(a)?(es)?(as)?(\(a\))?(\s+)?(:|\-)(\s+)?(?P<nome>.*?)\n/i", $description, $match);
        $author = $match['nome'] ?? '';
        $author = trim($author);
        if (strlen($author) > 34) {
            $arr = explode(" ", $author);
            $new_name = '';
            $idx = 0;
            foreach ($arr as $item) {
                $idx++;
                $new_name .= "$item ";
                if ($idx >= 2) {
                    break;
                }
            }
            $author = $new_name;
        }
        if (strlen($author) > 34) {
            $author = preg_replace(array("/(á|à|ã|â|ä)/", "/(Á|À|Ã|Â|Ä)/", "/(é|è|ê|ë)/", "/(É|È|Ê|Ë)/", "/(í|ì|î|ï)/", "/(Í|Ì|Î|Ï)/", "/(ó|ò|õ|ô|ö)/", "/(Ó|Ò|Õ|Ô|Ö)/", "/(ú|ù|û|ü)/", "/(Ú|Ù|Û|Ü)/", "/(ñ)/", "/(Ñ)/", '(ç)', '(Ç)'), explode(" ", "a A e E i I o O u U n N c C"), $author);
            // evita erros caso na hora de postar no db
            // o nome do autor tenha acentuação e substr abaixo quebre no local gerando caracteres inválido
            $author = preg_replace("/[^a-z]/i", "", $author);
            $author = substr($author, 0, 16);
        }
        $author = preg_replace("/[\x{00A0}\x{200B}-\x{200D}\x{FEFF}]/u", "", $author);
        // ^^ remove alguns caracteres especiais invisíveis
        $author = preg_replace("/\s+/"," ",$author); // remove múltiplos espaços caso aja
        $author = strip_tags($author);
        return trim($author);

    }


    public function getHTML($url): string
    {
        return file_get_contents($url) ?? '';
    }

    private function isMatch($pattern, $text): false|int
    {
        return preg_match($pattern, $text);
    }

    public function updateInfo($title, $author, $event_type, $video_id, $event_num): bool
    {

        $new_data = [
            "title" => $title,
            "video_id" => $video_id,
            "author" => $author,
            "event_type" => $event_type,
            "event_num" => $event_num
        ];
        return $this->MySense->updateVideoInfoByVideoID($new_data, $video_id);

    }


    public function addInfo($title, $author, $event_type, $video_id, $event_num, $publishedAt, $channel): bool
    {

        try {
            $data = new DateTime($publishedAt);
        } catch (\Exception $e) {
            $data = new DateTime();
            $this->Logs->register($e->getMessage() . " - publishedAt: $publishedAt", true);
        }
        $timestampUnix = $data->getTimestamp();
        $videoInfoInput = [
            "status_code" => 0,
            "attempts" => 0,
            "title" => $title,
            "video_id" => $video_id,
            "author" => $author,
            "event_type" => $event_type,
            "event_num" => $event_num,
            "channel" => $channel,
            "ex_date" => $timestampUnix
        ];
        return $this->MySense->addVideoInfo($videoInfoInput);
    }


    public function hasVideoAlready(string $video_id): bool
    {
        return $this->MySense->hasVideo($video_id);
    }
}