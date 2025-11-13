<?php
use Typesense\Client;
use Typesense\Exceptions\TypesenseClientError;
require_once __DIR__ . "/bootstrap.php";
$client = new Client(TS_CONFIG);
$MySense = new \App\MySense();


try {
    // Antes de executar qualquer outro script as collections devem serem definidas
    // A function defineCollectionsSchema() deve ser chamada uma vez
    $MySense->defineCollectionsSchema();
    echo "Collections definidas com sucesso.\n";
} catch (Exception $e) {
    echo "Erro ao definir collectins: " . $e->getMessage();
}

