<?php
const PRODUCTION = false;
if(!PRODUCTION){
    ini_set('display_errors',1);
}

/// Isso permite controlar se vai usar as legendas que já foram salvas em disco no momento do processamento
/// Ou se vai extrair as legendas novamente direto do YouTube
/// É interessante setar como false se as legendas do YouTube estiverem melhores no futuro
/// Isso não afeta as legends do Facebook, que sempre virão do que já foi salvo no passado
const USE_DISK_CAPTION_IF_AVAILABLE = true;
const USER_AGENT = "Mozilla/5.0 (Linux; Android 6.0; Nexus 5 Build/MRA58N) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/127.0.0.0 Mobile Safari/537.36";

const CHUNK_LENGTH = 260; // valor aproximado do tamanho de cada trecho/chunk da legenda extraída

const POST_AFTER_DAYS = 35; // As legendas serão extraídas apenas após esse período
// Em alguns casos depois do vídeo ser transmitido online, o canal pode remover partes do video, deixando o vídeo menor
// podendo acontecer que as legendas baixadas antes da edição no vídeo estejam desincronizadas com o vídeo após a edição,
// esperar alguns dias depois da transmissão irá diminuir as chances disso acontecer,
// uma vez que essas edições nos vídeos costumam acontecer nos primeiros dias/semanas após a live


const EXECUTION_INTERVAL = 1; // Intervalo em minutos entre um processo e outro - Não confundir com $execution_timeout
// Quando um cron chama o script extract_captions.php o código só realizará o processamento caso tenha um intervalo entre
// uma chamada e outra maior que EXECUTION_INTERVAL

const YOUTUBE_CHANNEL_ID = 'UCFllSbD0-d6gnhQa1htGnJA'; // ID do canal Tertuliarium
// Obviamente se estiver a indexar outro canal o valor acima deve ser mudado
const YOUTUBE_API_KEY = '';


const MAX_ATTEMPTS = 7; // Quantas vezes o script vai tentar extrair uma legenda do YouTube
// Alguns vídeos podem não terem legendas


const DO_YT_LOGIN = true; // Fazer ou não login no YouTube
// Geralmente é necessário quando o script não está na rede doméstica, mas em Cloud

const YOUTUBE_COOKIE_FILE_PATH = __DIR__.'/youtube_cookies.txt';
// Caso DO_YT_LOGIN acima esteja marcada como true, o arquivo youtube_cookies.txt deve conter os cookies
// Obs: Criar e usar uma conta do YouTube especificamente para isso
// Verificar instruções em README.MD



## Typesense Configuration
const TS_API_KEY = ""; // Typesense API key
// Para ver sua API key do Typesense no Linux use o comando: cat /etc/typesense/typesense-server.ini
const TS_PORT = 8108;
const TS_HOST = "localhost";
const TS_PROTOCOL = "http";


//
const VOYAGEAI_API_KEY = ""; // Obter em https://dashboard.voyageai.com/organization/api-keys
const VOYAGE_EMBEDDING_MODEL = "voyage-3-large";
const VECTOR_DIMENSION = 1024;


const GOOGLE_EMBEDDING_MODEL = ""; // Não será utilizado, deixar em branco
const GOOGLE_API_KEY = ''; // Google Gemini - Não será utilizado, deixar em branco


# MySQL Configuration
const DB_CONFIG = [
    "driver" => "mysql",
    "host" => "localhost",
    "port" => "3306",
    "dbname" => "busca_em_videos",
    "username" => "admin",
    "passwd" => "love",
    "options" => [
        PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4",
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_OBJ,
        PDO::ATTR_CASE => PDO::CASE_NATURAL
    ]
];

