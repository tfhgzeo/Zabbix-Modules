# FortiGate Logs para Zabbix

Módulo de frontend para consultar e analisar logs FortiGate armazenados no APM do Zabbix 8. Ele usa a sessão e as permissões do usuário conectado e consulta os dados pela API de logs APM do Zabbix. Não acessa o ClickHouse diretamente e não armazena credenciais.

- **Autor:** gmoreira
- **Versão:** 1.2.3
- **Repositório:** [tfhgzeo/Zabbix-Modules](https://github.com/tfhgzeo/Zabbix-Modules)

## O que o módulo oferece

- Telas separadas para logs de tráfego, Web Filter e eventos de sistema.
- Filtros de período nativos do Zabbix, filtros específicos por tela e seleção de hosts/grupos usando os seletores do frontend.
- Correlação entre os logs e hosts do Zabbix pela serial do FortiGate (`devid`), com link para o menu contextual nativo do host.
- Detalhes do log organizados por campos, além do corpo original completo, inicialmente recolhido.
- Waterfall para explorar os eventos de uma sessão de tráfego e abrir os detalhes de cada registro.
- Mapa Sankey de relacionamento entre endereços de origem e serviços, com inspeção dos logs de cada conexão.
- Tabelas com colunas configuráveis, ordenáveis por arrastar e redimensionáveis.
- Interface em português brasileiro quando o idioma do perfil Zabbix estiver em português; em inglês, os textos originais permanecem em inglês.

## Requisitos

- Zabbix 8.0 com suporte a APM habilitado no frontend e no servidor/proxy aplicável.
- Fonte de dados APM/telemetria configurada e acessível ao Zabbix.
- Logs FortiGate já enviados ao APM, por exemplo por um OpenTelemetry Collector que recebe syslog e exporta os logs para o provedor configurado no Zabbix.
- Usuário com permissão para consultar os logs APM e visualizar os hosts/grupos que deseja correlacionar.

O módulo considera registros cujo corpo contenha `devid`, `serial` ou `serial_number`. A serial é extraída do corpo do log FortiGate.

## Idioma da interface

Os textos próprios do módulo acompanham o idioma definido no perfil de cada usuário do Zabbix. Com o idioma em português, os menus, filtros, tabelas, detalhes, trace e mapa são exibidos em português brasileiro. Com o idioma em inglês, permanecem em inglês. A configuração é individual por usuário; altere-a no perfil do Zabbix e recarregue a página.

## Instalação

1. Copie a pasta `fortigate-logs` para o diretório de módulos do frontend. O caminho padrão em muitas instalações é:

   ```text
   /usr/share/zabbix/modules/fortigate-logs
   ```

2. No frontend, acesse **Administration → General → Modules**.
3. Selecione **Scan directory** e habilite **FortiGate Logs**.
4. Recarregue o frontend. O menu **Analyzer** terá os links **Traffic Logs**, **Web Filter Logs** e **Event System Logs**.

### Instalação com Docker Compose

Monte a pasta do módulo no serviço do frontend Zabbix. Ajuste o nome do serviço e o caminho local ao seu projeto:

```yaml
services:
  zabbix-web:
    volumes:
      - ./modules/fortigate-logs:/usr/share/zabbix/modules/fortigate-logs:ro
```

O caminho à esquerda dos dois-pontos deve apontar para a pasta do módulo no host; o caminho à direita deve ser o diretório de módulos dentro do container. Com um bind mount somente leitura, atualize os arquivos no host e recrie/reinicie o serviço do frontend conforme sua configuração Compose. Depois, faça novo scan dos módulos no frontend se necessário.

## Correlação com hosts

Para associar os registros a um host, adicione ao host que representa o FortiGate a tag:

```text
Tag: fortigate_serial
Value: <serial do equipamento>
```

O valor deve ser igual ao `devid` do log. A comparação ignora maiúsculas/minúsculas e espaços nas extremidades. A correlação **não** usa o IP de origem/destino do tráfego nem o IP de gerenciamento do FortiGate. Se mais de um host tiver a mesma serial, os hosts correspondentes serão apresentados; se nenhum corresponder, o registro aparece como não vinculado.

Os filtros **Host** e **Host groups** usam os seletores nativos do Zabbix e restringem os logs por essa correlação de serial. Ao clicar no nome do host associado, o módulo abre o menu contextual padrão de host do Zabbix.

## Telas do Analyzer

### Traffic Logs

Lista registros `type=traffic`, incluindo tráfego encaminhado e outras categorias de log de tráfego disponíveis no APM. A tabela apresenta campos como horário, severidade, tipo/subtipo, ação, host, origem, destino, serviço e mensagem. A linha inteira pode ser selecionada para abrir os detalhes.

Filtros disponíveis: **Host**, **Host groups**, **Service**, **Destination**, **Source**, **Severity**, **Action**, **Contains** e período. Os campos de texto aceitam valores digitados; a busca é aplicada aos campos FortiGate correspondentes. A severidade segue os oito níveis FortiGate: Emergency, Alert, Critical, Error, Warning, Notification, Information e Debug.

### Web Filter Logs

Apresenta em uma tela própria os registros `type=utm` e `subtype=webfilter`, para facilitar a análise independente do tráfego comum. Exibe informações disponíveis como evento/categoria, ação, origem, destino/URL, hostname, serviço, método HTTP, perfil, erro e mensagem. A ação/result é destacada; a tela não usa badge de severidade na tabela.

Filtros disponíveis: **Host**, **Host groups**, **Event**, **Service**, **Destination**, **Source**, **Severity**, **Action**, **Contains** e período. Isso permite, por exemplo, filtrar `eventtype`, hostname/URL ou `action=blocked`, conforme os campos presentes no registro.

### Event System Logs

Lista registros `type=event` e `subtype=system`, como eventos administrativos, alterações de configuração e estatísticas de interfaces ou DHCP. A coluna e o filtro **Event** usam a descrição `logdesc`; quando ausente, usam o tipo/subtipo do registro. O filtro **Contains** pesquisa o conteúdo do log.

Filtros disponíveis: **Host**, **Host groups**, **Event**, **Severity**, **Contains** e período. A tabela mostra a mensagem do evento e usa badges para severidade.

### Filtros de tempo e tabelas

As três telas de logs usam o seletor nativo de período do Zabbix. O período selecionado é usado na consulta dos registros. As tabelas têm paginação e permitem personalizar a apresentação: abrir o seletor de colunas para mostrar/ocultar campos, arrastar os cabeçalhos para mudar a ordem e arrastar a borda de uma coluna para ajustar sua largura. A disposição fica salva no armazenamento local do navegador, separada por tela e navegador; **Reset layout** restaura a organização inicial.

## Detalhes dos logs

Clicar em uma linha abre o painel de detalhes, com os campos interpretados agrupados por assunto. Campos sem valor são omitidos. Dependendo do tipo de log, são exibidos:

- **General:** data/hora, nome do equipamento, serial, VDOM, descrição, tipo e subtipo.
- **Source / Destination:** usuário, IPs, portas, interfaces e países, quando fornecidos.
- **Action and policy:** ação, serviço, protocolo, política e dados de NAT.
- **Security:** nível, aplicação, categoria, perfil e informações do Web Filter.
- **Event:** mensagem, URL/hostname, método HTTP, tipo de evento e dados do evento.
- **Configuration:** caminho, objeto e atributos alterados (`cfgpath`, `cfgobj`, `cfgattr`), quando presentes.
- **Session and traffic:** ID de sessão, duração informada pelo FortiGate, bytes e pacotes enviados/recebidos.
- **Other:** ID do log, timezone e outros atributos relevantes disponíveis.

O grupo **Complete log** contém o corpo original recebido do FortiGate e inicia recolhido. A data/hora formatada segue o fuso horário do usuário no Zabbix.

## Trace de sessão

Nos detalhes de um log de tráfego que tenha serial e `sessionid`, o botão **Trace this session** abre a timeline waterfall da sessão. A consulta procura logs APM da mesma serial, VDOM e ID de sessão, dentro de uma janela de 24 horas antes e depois do registro selecionado.

Cada linha representa um evento de log. A barra começa no timestamp do evento e termina no timestamp do evento seguinte; portanto, esse intervalo é uma representação visual da sequência de registros e **não** o campo FortiGate `duration`. O último registro é mostrado como marcador pontual. A escala inclui margem antes e depois da sessão. Quando os campos permitem inferir as duas direções, a visualização mostra Forward e Return; uma resposta ausente para serviços de requisição/resposta reconhecidos pode ser indicada como falha. Clique em um item do waterfall para abrir os detalhes daquele log.

O trace é uma timeline construída a partir dos logs disponíveis, não é captura de pacotes nem um trace distribuído com spans de aplicação. A consulta limita os registros retornados pelo APM a 5.000; com alto volume, parte da sessão pode não estar incluída.

## Mapa de relacionamento de tráfego

O mapa usa D3.js e `d3-sankey`, distribuídos junto com o módulo, sem carregar bibliotecas de CDN. Ele relaciona **Source → Service**: os IPs de origem formam um lado e os serviços FortiGate formam o outro. A largura das conexões representa a quantidade de logs; cada serviço mantém uma cor determinística e a legenda identifica as cores. Linhas tracejadas indicam conexões com registros bloqueados ou com `action=close` e nível `error`.

O mapa não está no menu lateral. Para abri-lo a partir do menu contextual do host, configure no Zabbix um script global do tipo URL:

- **Name:** `FortiGate Traffic Relationship Map`
- **Scope:** manual host action
- **Type:** URL
- **URL:** `https://<ZABBIX_BASE_URL>/zabbix.php?action=fortigate.relations&hostids[]={HOST.ID}`
- **Menu path:** `FortiGate Analyzer`

Substitua `<ZABBIX_BASE_URL>` pela URL usada pelos usuários para acessar o frontend. Se o Zabbix estiver instalado em um subdiretório, mantenha esse prefixo antes de `/zabbix.php`. A disponibilidade do menu contextual depende dessa configuração no Zabbix; o módulo não cria esse script automaticamente.

No mapa, **Host** seleciona hosts pelo seletor nativo e **Service**, **Source** e **Destination** aceitam texto livre. A correlação do host continua sendo feita pela tag `fortigate_serial` e pela serial no log. Clique em uma conexão para abrir a lista de logs daquele par origem/serviço; os destinos aparecem nessa lista. Clique em um log da lista para abrir os detalhes completos. A visualização limita os principais nós e conexões para manter o mapa legível e respeita o período e os filtros de tráfego aplicáveis.

As licenças das bibliotecas incluídas estão documentadas em [`THIRD_PARTY_NOTICES.md`](THIRD_PARTY_NOTICES.md).

## Limites e diagnóstico

O módulo busca até **5.000 logs** recentes na API do APM e depois aplica filtros e correlação no frontend do módulo. Em instalações com grande volume, registros mais antigos podem ficar de fora do limite. Se a tela estiver vazia, confirme:

1. Se os logs aparecem na tela APM nativa para o mesmo período.
2. Se o período e os filtros selecionados abrangem os registros esperados.
3. Se o corpo dos registros contém `devid`, `serial` ou `serial_number`.
4. Se a serial do log corresponde à tag `fortigate_serial` do host.
5. Se o usuário tem permissão para consultar os logs APM e visualizar os hosts/grupos.
6. Se o módulo está habilitado em **Administration → General → Modules**.

O módulo só apresenta os campos que existem em cada registro. A estrutura dos logs pode variar conforme o modelo, a versão do FortiOS, o tipo de evento e os perfis de segurança configurados.

## Estrutura do módulo

```text
fortigate-logs/
├── actions/                 # Consultas APM, filtros e classificação por tipo de log
├── assets/js/               # Interações da tabela/mapa e bibliotecas D3 locais
├── views/                   # Telas de logs, detalhes, trace e mapa de relacionamento
├── manifest.json            # Identidade, versão, assets e actions do módulo
├── Module.php               # Menu Analyzer do frontend
└── THIRD_PARTY_NOTICES.md   # Licenças das dependências incluídas
```
