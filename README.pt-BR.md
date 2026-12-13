# Simple ARK (PubID) — OMP 3.5.x

[![Español](https://img.shields.io/badge/Espa%C3%B1ol-57606a?style=for-the-badge)](./README.md) [![English](https://img.shields.io/badge/English-57606a?style=for-the-badge)](./README.en.md) [![Português](https://img.shields.io/badge/Portugu%C3%AAs-0969da?style=for-the-badge)](./README.pt-BR.md)

**Plugin para a cunhagem, a gestão e a resolução de identificadores persistentes ARK no Open Monograph Press (OMP).**

Projeto desenvolvido por Ismael Cáceres-Correa, no âmbito da Sociedad Realidad e Historia, Concepción, Chile.

## Apresentação

O Simple ARK (PubID) permite que editoras acadêmicas gerenciem identificadores ARK (Archival Resource Key) para seus livros, capítulos e versões editoriais diretamente no OMP. O projeto promove a justiça tecnológica, a autonomia editorial e a interoperabilidade por meio de uma infraestrutura de identificação persistente acessível a editoras com recursos financeiros e técnicos limitados.

O plugin funciona de forma autônoma e permite a integração com o aplicativo Simple ARK por meio de API.

## Versões e ambiente de testes

| Plugin | OMP | PHP |
|---|---|---|
| 2.0.0.0 | 3.5.0-5 | 8.4 |
| 2.0.0.0 | 3.5.0-6 | 8.4 |
| 2.0.0.0 | 3.5.0-7 | 8.4 |

## Instalação e configuração

1. Baixe o pacote de instalação na [Release para OMP 3.5.x](https://github.com/realidadehistoria/simpleark/releases/tag/omp-3.5-v2.0.0.0).
2. Instale-o pela interface de administração de plugins do OMP e habilite-o no selo editorial correspondente. O diretório do plugin é `plugins/pubIds/simplearkpubid/`.
3. Configure o NAAN, a modalidade de atribuição, os ombros (*shoulders*) e a URL base de resolução (NMA).
4. Habilite a atribuição de ARK a livros e capítulos de acordo com as necessidades do selo editorial.
5. Caso utilize um resolvedor externo, configure a delegação correspondente e verifique a resolução dos identificadores.

O NAAN pode ser solicitado gratuitamente por meio da [ARK Alliance](https://arks.org/). A URL base de resolução padrão é `https://n2t.net/`.

Antes de atualizar uma instalação, faça uma cópia de segurança do banco de dados e dos arquivos. Instalações de desenvolvimento com uma versão registrada superior a 2.0.0.0 exigem a normalização controlada do registro de versão, preservando as configurações e os ARK atribuídos.

## Características técnicas

### Cunhagem e gestão

- ARK independentes para livros, capítulos e suas versões editoriais.
- Atribuição manual, cunhagem local e cunhagem por meio de API.
- Geração sequencial alfanumérica ou numérica e geração aleatória com caracteres de controle.
- Ombros diferenciados para livros e capítulos de cada coleção, incluindo livros fora de coleção.
- Atribuição, reatribuição e remoção individual ou em massa.
- Controle de unicidade em toda a instalação por meio de bloqueios de banco de dados.
- Detecção de conflitos entre ARK preexistentes sem alterar suas atribuições.
- Configuração independente por selo editorial e armazenamento por meio de `pub-id::ark` nos metadados nativos do OMP.

### Resolução

- Resolvedor local integrado e página de status do serviço.
- Compatibilidade com N2T, ARK-CAICYT e resolução delegada por meio do Simple ARK.
- Equivalência de hifens nos nomes ARK, preservando a sintaxe dos qualificadores e das inflexões e os valores armazenados.
- Qualificadores de idioma, formato e versão; identificação das versões dos capítulos por meio de `source_chapter_id`.
- Resolução de representações locais de livros e capítulos e de formatos remotos associados a livros.
- Verificação da visibilidade pública dos objetos e isolamento entre selos editoriais.

| Sufixo ou inflexão | Função |
|---|---|
| `.pdf`, `.xml`, `.html` | Representação em um formato específico |
| `.es`, `.en`, `.pt` | Seleção de idioma |
| `.es.pdf` | Combinação de idioma e formato |
| `.1`, `.current`, `.latest`, `.first`, `.previous`, `.next` | Seleção de versão |
| `?`, `?erc` | Electronic Resource Citation (ERC) |
| `??`, `?erc-support` | ERC e informações sobre o compromisso de persistência do NAAN |
| `?info`, `?cite` | Informações descritivas e bibliográficas |
| `?formats`, `?languages`, `?versions` | Inventários de formatos, idiomas e versões |
| `?partof` | Relação com o livro ou a coleção correspondente |
| `?all` | Inventário de informações e representações |

A disponibilidade de cada qualificador depende dos recursos e metadados registrados no OMP. Para consultas ERC por meio de resolvedores externos, recomendam-se as formas explícitas `?erc` e `?erc-support`.

### Citação e negociação de conteúdo

Integração com Citation Style Language (CSL) para incluir ARK, ou ARK e DOI, nas citações bibliográficas. O serviço `?info` recupera os metadados do livro ou capítulo e da versão correspondente.

| Formato | Tipo de conteúdo HTTP |
|---|---|
| HTML | `text/html` |
| JSON | `application/json` |
| CSL-JSON | `application/vnd.citationstyles.csl+json` |
| ERC | `text/plain` |
| RIS | `application/x-research-info-systems` |
| BibTeX | `application/x-bibtex` |

O formato pode ser solicitado pelo cabeçalho `Accept` ou pelo parâmetro `format` (por exemplo, `?info&format=csl-json`). A seleção explícita tem prioridade; a negociação considera os valores `q` e utiliza `Vary: Accept`. Solicitações de formatos indisponíveis retornam HTTP 406.

O gancho (*hook*) `SimpleARK::info` (contrato 1) permite que outros plugins da PKP ampliem as respostas HTML e JSON com informações públicas adicionais. Consulte [INFO-EXTENSION-HOOK.md](INFO-EXTENSION-HOOK.md).

### API e portabilidade

- **API do Simple ARK:** conexão com o aplicativo autônomo para cunhar identificadores e sincronizar vinculações.
- **API do PubID:** acesso por serviços externos, incluindo o JATS Studio, para solicitar ARK de livros e capítulos por HTTPS e tokens de autenticação específicos de cada selo editorial.
- **Exportação TSV:** arquivo de vinculações com três colunas: ARK, tipo de vinculação (`z OMP`) e URL canônica. Permite preservar os registros e importá-los no Simple ARK. Verifique a visibilidade dos registros antes de compartilhá-los ou importá-los em um resolvedor público.

Em determinadas configurações do OMP 3.5.x, o endereço da API do PubID deve incluir o segmento de idioma do contexto (por exemplo, `/pt/simpleark/api`).

### Interface

Interface em espanhol, inglês, português, português do Brasil, francês e árabe. Inclui um bloco opcional de ajuda pública sobre o uso avançado de ARK, visível nos temas e páginas que exibem a barra lateral nativa do OMP.

## Autoria e licença

**Autor, desenvolvedor e titular dos direitos autorais do código próprio:** Ismael Cáceres-Correa.

**Organização:** Sociedad Realidad e Historia, Concepción, Chile.

O código próprio é distribuído sob a GNU Affero General Public License versão 3 (AGPL-3.0-only). Os componentes de terceiros mantêm suas respectivas licenças. Consulte [LICENSE](LICENSE), [LICENSING.md](LICENSING.md) e [ATTRIBUTION.md](ATTRIBUTION.md).

## Recursos

- [Projeto Simple ARK](https://github.com/realidadehistoria/simpleark)
- [Simple ARK — aplicativo autônomo](https://github.com/realidadehistoria/simpleark/tree/simpleark-php)
- [Open Monograph Press](https://pkp.sfu.ca/software/omp/)
- [ARK Alliance](https://arks.org/)
- [N2T](https://n2t.net/)
- [ARK-CAICYT](https://ark.caicyt.gov.ar/)
- [Citation Style Language](https://citationstyles.org/)
