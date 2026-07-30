# Busca em Videos - Indexador
Obs: É possível que o script de extração das legendas do YouTube não funcione em um ambiente cloud, fora de uma rede doméstica.
# Objetivo: 
O objetivo deste projeto é permitir indexação das transcrições de videos de um canal no YouTube para então poder 
encontrar com certa precisão o vídeo e o momento onde foi citado determinado assunto/tópico pesquisado.
# Observação
Este projeto faz apenas a parte da indexação, veja o outro repositório que disponibiliza uma interface de pesquisa.

### Segurança

A pasta "Indexador" deve ficar fora da pasta publica, geralmente /var/www/html ou a public_html para não ser 
acessada por qualquer um na internet ou bots.

# Database
Base de dados: Este projeto usa principalmente Typesense (local e open source) como search engine e MySQL para algumas tarefas específicas.

Typesense foi escolhido por oferecer uma busca super-rápida, e hibrida (vetorial e busca padrão), com resultados 
que achei superior ao MySQL tanto em velocidade quanto em qualidade dos resultados retornados para este projeto em específico.

## Como instalar Typesense
A instalação é simples, confira esta página https://typesense.org/docs/guide/install-typesense.html#deb-package-on-ubuntu-debian
## API Key Typesense
Após a instalação você poderá obter a API key rodando o seguinte comando no Linux Debian/Ubuntu 

```shel
cat /etc/typesense/typesense-server.ini
```

edite o arquivo config.php adicionando esta API key a constante `TS_API_KEY`. 

Essa chave será utilizada para fazer requisições na API REST em localhost do Typesense utilizando a linguagem PHP.
## Collections
Execute o arquivo `dev_use.php` uma vez para que as collections onde os dados serão armazenados sejam definidas.
```shell
php dev_use.php
```

## MySQL
Alguns logs, estatísticas de acesso e outras funções são feitas no MySQL.

Este repositório contem duas bases de dados MySQL que devem serem importadas, `system_logs.sql` e `busca_em_videos.sql`

Faça a configuração de acesso no arquivo config.php para username, password e o nome da base.

# Dependências
Via terminal, na pasta raíz deste projeto execute o comando para instalação de algumas dependências.
```shel
composer update
```

# Serviços externos
## YouTube API
Para lista vídeos de um canal é utilizado a API gratuita do YouTube (YouTube Data API v3).

Existe muito conteúdo na internet explicando como obter essa chave API, a exemplo este
vídeo https://www.youtube.com/watch?v=uz7dY8qTFJw 

Após copiar sua chave, sete para `YOUTUBE_API_KEY` em config.php. 

## Voyage AI
A Voyage AI fornece embedding e rerankers de última geração.

Aqui utilizamos esses dois serviços para uma busca de vetorial de qualidade e reclassificação dos resultados da busca.

Os primeiros 200 milhões de tokens para voyage-3-large são gratuitos para cada conta na Voyage AI. Esse é um valor bem
generoso e suficiente para indexação de muito conteúdo. 

Após a criação de uma conta na Voyage AI, visite https://dashboard.voyageai.com/organization/api-keys para obtenção de 
uma chave para acesso à API, a faça a configuração no arquivo config.php

# Obtenção das Transcrições
Para obtenção das transcrições/legendas do YouTube neste projeto, faremos uso do yt-dlp, uma ferramenta de linha de comando de código aberto.

Confira como instalar no repositório da ferramenta no GitHub https://github.com/yt-dlp/yt-dlp/wiki/Installation
## YouTube Cookies
Quando você usa o yt-dlp na sua rede doméstica é provável que não tenha necessidade de login para download das legendas,
no entanto, em uma hospedagem cloud é bem provável que você precise fazer login no YouTube, para isso será necessário 
baixar cookies associados a uma conta Google logada no YouTube. 

Recomendo fortemente que crie uma conta no Gmail (conta Google) e depois com a mesma conta um canal no YouTube apenas 
para este propósito de uso evitando expor a sua conta principal.

Faça login no YouTube em uma aba anônima (para evitar que os cookies sejam rotacionados) com esta conta, 
e use uma extensão de confiança para baixar os cookies. 

Não estou a atestar confiabilidade, mas eu uso esta https://chromewebstore.google.com/detail/get-cookiestxt-locally/cclelndahbckbenkjhflpdbgdldlbecc
Dê permissão a extensão para funcionar mesmo em modo navegação anônima. 

Acesse na aba anônima onde você logou no YouTube https://www.youtube.com/robots.txt e faça o download dos cookies no formato Netscape.

Saia da aba anônima, copie os cookies e cole no arquivo youtube_cookies.txt 

Obs: O desejado é que os cookies fiquem ativos o máximo de tempo possível, no entanto, é possível que eles deixem de ser
válidos em algum momento, sendo necessária renovação manual caso aconteça.


# Scripts
Ao fazer todas as configurações necessárias no arquivo config.php, tudo estará pronto para a indexação.
### extract_video_info.php
Primeiramente é necessário indexar uma listagem de todos os vídeos do canal do YouTube em questão.

Para tal execute o arquivo extract_video_info.php via terminal: 
```shell
php extract_video_info.php
```
A execução deste script pode levar alguns minutos, quanto mais vídeos o canal possuir, maior o tempo para a indexação. 

No geral isso leva menos de 10 minutos. 

O script não deve ser interrompido durante a primeira execução, a razão para isso é que 
o script está programado para indexar todos videos de um canal na primeiro vez que é executado, 
mas da segunda vez em diante ele só lista e indexa os últimos 50 vídeos mais recentes encontrados, 
assim evitamos ter que listar todos videos de um canal cada vez que o script for chamado.

Você pode ativar um cron para chamar este script todos os dias ou mesmo mais de uma vez por dia, ele irá indexar as informações
sobre os novos vídeos encontrados.

Para ficar claro, este script não indexa as transcrições/legendas dos vídeos, 
apenas informações como título e id do vídeo que serão posteriormente utilizadas pelo script `extract_captions.php` 
para extração das legendas e indexação na base.

### extract_captions.php
Após a execução do script acima finalizada, podemos então executar o script extract_captions.php, 
ele, sim, irá baixar e indexar o conteúdo das legendas na nossa base.
Execute:
```shell
php extract_captions.php
```
Recomendo que a primeira execução seja manual via terminal para poder visualizar e corrigir qualquer erro que possa aparecer.

Quando estiver tudo certo poderá ativar um cron para executar o script periodicamente. 

Poderá ativar um cron para rodar o script a cada intervalo de 1 minuto, por exemplo.

Favor não executar este script em mais de uma instância concomitantemente para evitar duplicação de informações.

# Tabela logs
A tabela logs da base de dados busca_em_videos (no MySQL) irá registrar erros, principalmente durante a indexação inicial
é bom dar uma olhada periódica nos registros para visualizar possíveis erros registrados.

# Transcrições Para Download
Está disponível para download mais de 9000 transcrições para o canal Tertuliarium, para quem desejar realizar algum 
projeto ou pesquisa em cima disso, poderá realizar o download via Dropbox aqui https://www.dropbox.com/scl/fi/n8qpkk01i35jmr13z5ic4/transcricao_tertuliarium_youtube_e_facebook_30_07_2026.zip?rlkey=zitp3tbi934k2x5nd8pwrnt6t&st=ucrgp532&dl=1

Inclusive se desejar poderá baixá-las e utilizar aqui mesmo neste projeto, basta colocar o conteúdo baixado nas respectivas pastas 
`captions_files` e `fb_captions`, isso permitirá a você uma indexação muito mais rápida.

Possui também algumas legendas que não serão encontradas no YouTube, foram obtidas pelo Facebook anos atrás, algumas 
dessas legendas possui qualidade superior as do YouTube.

Obviamente isso só fará sentido se estiver indexando o conteúdo do canal Tertuliarium.

# Fazendo Busca nos Dados
O código deste repositório permite apenas a indexação do conteúdo.

Confira este repositório criado especificamente para fornecer uma API de acesso ao conteúdo indexado por aqui.

Link: https://github.com/EliasPereirah/BuscaEmVideos-API

