# Simple ARK (PubID) — OPS 3.5.x

[![Español](https://img.shields.io/badge/Espa%C3%B1ol-57606a?style=for-the-badge)](./README.md) [![English](https://img.shields.io/badge/English-57606a?style=for-the-badge)](./README.en.md) [![Português](https://img.shields.io/badge/Portugu%C3%AAs-0969da?style=for-the-badge)](./README.pt-BR.md)

**Plugin para a cunhagem, a gestão e a resolução de identificadores persistentes ARK no Open Preprint Systems (OPS).**

Projeto desenvolvido por Ismael Cáceres-Correa no âmbito da Sociedad Realidad e Historia, Concepción, Chile.

## Apresentação

O Simple ARK (PubID) permite que servidores de preprints gerenciem identificadores ARK (Archival Resource Key) para preprints e suas versões editoriais diretamente no OPS. O projeto promove a justiça tecnológica, a autonomia editorial e a interoperabilidade por meio de uma infraestrutura de identificação persistente acessível a equipes com recursos financeiros e técnicos limitados. O plugin funciona de forma autônoma e permite a integração com o aplicativo Simple ARK por meio de API.

## Versões e ambiente de testes

| Plugin | OPS | PHP |
|---|---|---|
| 2.0.0.0 | 3.5.0-5 | 8.4 |
| 2.0.0.0 | 3.5.0-6 | 8.4 |
| 2.0.0.0 | 3.5.0-7 | 8.4 |

## Instalação e configuração

1. Baixe o pacote de instalação na [release para OPS 3.5.x](https://github.com/realidadehistoria/simpleark/releases/tag/ops-3.5-v2.0.0.0).
2. Instale-o pela interface de administração de plugins do OPS e habilite-o no servidor de preprints correspondente. Seu diretório é `plugins/pubIds/simplearkpubid/`.
3. Configure o NAAN, a modalidade de atribuição, os ombros por seção e a URL base de resolução (NMA).
4. Habilite a atribuição de ARK às versões dos preprints e, quando pertinente, a relação com a versão definitiva publicada.
5. Configure a delegação caso utilize um resolvedor externo e verifique a resolução dos identificadores.

O NAAN pode ser solicitado gratuitamente por meio da [ARK Alliance](https://arks.org/). A URL base de resolução padrão é `https://n2t.net/`.

Antes de atualizar, faça um backup do banco de dados e dos arquivos. Instalações de desenvolvimento com uma versão registrada superior a 2.0.0.0 exigem a normalização controlada do registro de versão, preservando as configurações e os ARKs atribuídos.

## Características técnicas

### Cunhagem e gestão

- ARKs independentes para as versões editoriais dos preprints.
- Atribuição manual, cunhagem local e cunhagem por meio de API.
- Geração sequencial alfanumérica ou numérica e geração aleatória com caracteres de verificação.
- Ombros diferenciados por seção, com a possibilidade de cunhar identificadores sem ombro.
- Atribuição, reatribuição e exclusão individual ou em lote.
- Controle de unicidade em toda a instalação por meio de bloqueios no banco de dados e detecção de conflitos entre ARKs preexistentes.
- Configuração independente por servidor de preprints e armazenamento por meio de `pub-id::ark` nos metadados nativos do OPS.

### Relação com a versão definitiva publicada

A opção `vorArk` permite vincular o preprint ao ARK da versão definitiva publicada (*Version of Record*, VoR). O campo aceita um identificador ARK ou uma URL HTTPS de resolução ARK e armazena o identificador nos metadados da versão editorial correspondente. A relação pode ser exibida publicamente quando essa funcionalidade está habilitada no contexto.

### Resolução

- Resolvedor local integrado e página de status do serviço.
- Compatibilidade com N2T, ARK-CAICYT e resolução delegada por meio do Simple ARK.
- Equivalência de hífens nos nomes ARK, preservando a sintaxe dos qualificadores e das inflexões e os valores armazenados.
- Seleção de versões editoriais e representações documentais locais ou remotas por meio de qualificadores de formato e idioma.
- Controle de visibilidade pública e isolamento entre servidores de preprints.

| Sufixo ou inflexão | Função |
|---|---|
| `.pdf`, `.xml`, `.html` | Representação em determinado formato |
| `.es`, `.en`, `.pt` | Seleção de idioma |
| `.es.pdf` | Combinação de idioma e formato |
| `.1`, `.current`, `.latest`, `.first`, `.previous`, `.next` | Seleção de versão |
| `?`, `?erc` | Electronic Resource Citation (ERC) |
| `??`, `?erc-support` | ERC e informações sobre os compromissos de persistência do NAAN |
| `?info`, `?cite` | Informações descritivas e bibliográficas |
| `?formats`, `?languages`, `?versions` | Inventários de formatos, idiomas e versões |
| `?all` | Inventário de informações e representações |

A disponibilidade dos qualificadores depende dos recursos e metadados registrados no OPS. Para consultas ERC por meio de resolvedores externos, recomendam-se as formas explícitas `?erc` e `?erc-support`.

### Citação e negociação de conteúdo

Integração com Citation Style Language (CSL) para incorporar ARKs, ou ARKs e DOIs, às citações bibliográficas. O serviço `?info` recupera os metadados da versão selecionada do preprint.

| Formato | Tipo de conteúdo HTTP |
|---|---|
| HTML | `text/html` |
| JSON | `application/json` |
| CSL-JSON | `application/vnd.citationstyles.csl+json` |
| ERC | `text/plain` |
| RIS | `application/x-research-info-systems` |
| BibTeX | `application/x-bibtex` |

O formato pode ser solicitado pelo cabeçalho `Accept` ou pelo parâmetro `format` (por exemplo, `?info&format=csl-json`). A seleção explícita tem prioridade; a negociação considera os valores `q`, utiliza `Vary: Accept` e prevê HTTP 406 quando um formato não está disponível. As exportações bibliográficas dependem dos formatos disponíveis no serviço.

O hook `SimpleARK::info` (versão 1 do contrato) permite que outros plugins do PKP ampliem as respostas HTML e JSON com informações públicas adicionais.

### API e portabilidade

- **API do Simple ARK:** conexão por HTTPS e token de autenticação para cunhar identificadores e sincronizar vinculações com o aplicativo autônomo.
- **Exportação TSV:** arquivo com três colunas: ARK, tipo de vinculação (`z OPS`) e URL canônica da versão. Facilita a preservação das vinculações e sua importação no Simple ARK. Verifique a visibilidade dos registros antes de compartilhar o arquivo ou importá-lo em um resolvedor público.

### Interface

Interface em espanhol, inglês, português, português do Brasil, francês e árabe. Inclui um bloco opcional de ajuda pública sobre o uso avançado de ARK, visível nos temas e nas páginas que exibem a barra lateral nativa do OPS.

## Autoria e licença

**Autor, desenvolvedor e titular dos direitos autorais do código próprio:** Ismael Cáceres-Correa.

**Organização:** Sociedad Realidad e Historia, Concepción, Chile.

O código próprio é distribuído sob a GNU Affero General Public License versão 3 (AGPL-3.0-only). Os componentes de terceiros mantêm suas respectivas licenças. Consulte [LICENSE](LICENSE), [LICENSING.md](LICENSING.md) e [ATTRIBUTION.md](ATTRIBUTION.md).

## Recursos

- [Projeto Simple ARK](https://github.com/realidadehistoria/simpleark)
- [Simple ARK — aplicativo autônomo](https://github.com/realidadehistoria/simpleark/tree/simpleark-php)
- [Open Preprint Systems](https://pkp.sfu.ca/software/ops/)
- [ARK Alliance](https://arks.org/)
- [N2T](https://n2t.net/)
- [ARK-CAICYT](https://ark.caicyt.gov.ar/)
- [Citation Style Language](https://citationstyles.org/)
