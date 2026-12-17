<p align="center">
  <img src="./logo-dark.svg" alt="Simple ARK" width="450">
</p>




[![Español](https://img.shields.io/badge/Espa%C3%B1ol-57606a?style=for-the-badge)](./README.md) [![English](https://img.shields.io/badge/English-57606a?style=for-the-badge)](./README.en.md) [![Português](https://img.shields.io/badge/Portugu%C3%AAs%20do%20Brasil-0969da?style=for-the-badge)](./README.pt-BR.md)

**Infraestrutura tecnológica para a gestão autônoma de identificadores persistentes ARK na comunicação acadêmica.**

Projeto desenvolvido por Ismael Cáceres-Correa, no âmbito da Sociedad Realidad e Historia, Concepción, Chile.

## Apresentação

O Simple ARK facilita a adoção, a cunhagem, a gestão, a resolução e a preservação de identificadores persistentes ARK (Archival Resource Key) em revistas científicas, editoras acadêmicas e servidores de preprints.

O projeto fundamenta-se nos princípios da justiça tecnológica, da autonomia editorial e da interoperabilidade. Destina-se especialmente a revistas científicas com recursos financeiros, humanos e tecnológicos limitados, incluindo aquelas que, por diferentes circunstâncias, não conseguem atualizar suas plataformas de gestão editorial. A compatibilidade retroativa permite que essas revistas adotem e gerenciem adequadamente identificadores persistentes, preservem a identidade de suas publicações e disponham de mecanismos para transferir suas vinculações durante futuras migrações tecnológicas.

Recomenda-se a utilização de plataformas e ambientes de execução que recebam atualizações de segurança.

## Componentes

- **Simple ARK:** aplicativo autônomo desenvolvido em PHP e SQLite para a cunhagem, a gestão, a vinculação e a resolução de identificadores ARK.
- **Simple ARK (PubID):** plugin de identificadores públicos para Open Journal Systems (OJS), Open Monograph Press (OMP) e Open Preprint Systems (OPS).
- **Simple ARK (PubID roteador):** plugin complementar exigido por determinadas versões antigas do OJS. Sua denominação em inglês é Simple ARK Route Bridge.

O Simple ARK (PubID) pode funcionar de forma autônoma ou estabelecer uma conexão via API com o aplicativo Simple ARK.

## Versões e ambientes de teste

As seguintes distribuições foram desenvolvidas e validadas funcionalmente em instalações operacionais dos aplicativos do Public Knowledge Project (PKP).

| Plataforma | Versão do Simple ARK (PubID) | Versões testadas | PHP | Roteador necessário |
|---|---|---|---|---|
| OJS 3.5.x | 2.0.0.0 | 3.5.0-5, 3.5.0-6 e 3.5.0-7 | 8.4 | Não |
| OMP 3.5.x | 2.0.0.0 | 3.5.0-5, 3.5.0-6 e 3.5.0-7 | 8.4 | Não |
| OPS 3.5.x | 2.0.0.0 | 3.5.0-5 e 3.5.0-6 | 8.4 | Não |
| OJS 3.4.x | 1.1.0.0 | 3.4.0-10 | 8.4 | Não |
| OJS 3.3.x | 1.0.0.3 | 3.3.0-15 | 7.4 | Não |
| OJS 3.3.x | 1.0.0.3 | 3.3.0-22 | 8.4 | Não |
| OJS 3.2.x | 1.0.0.2 | 3.2.1-5 | 7.4 | Não |
| OJS 3.1.x | 1.0.0.1 | 3.1.2-4 | 7.4 | Sim |
| OJS 3.0.x | 1.0.0.0 | 3.0.2 | 5.6 | Sim |
| OJS 2.4.x | 0.1.0.0 | 2.4.8-5 | 5.6 | Sim |

**Data de consolidação:** 12 de dezembro de 2026.

- 9 distribuições do Simple ARK (PubID).
- 3 distribuições complementares do roteador.
- 7 famílias de versões do OJS.
- 3 aplicativos do PKP.
- 11 combinações de plataforma, versão e PHP testadas.
- 3 gerações do PHP: 5.6, 7.4 e 8.4.

As versões indicadas correspondem aos ambientes efetivos de validação. Outras combinações de versões dos aplicativos do PKP e do PHP exigem testes adicionais.

## Código-fonte, versões e downloads

Cada distribuição dispõe de sua própria ramificação de código-fonte, documentação README, página de lançamento (Release) e pacote para download. Selecione a distribuição correspondente à sua plataforma e versão.

| Plataforma | Versão | Código-fonte | Release | Download direto |
|---|---|---|---|---|
| OJS 3.5.x | 2.0.0.0 | [Código-fonte](https://github.com/realidadehistoria/simpleark/tree/ojs-3.5) | [Release](https://github.com/realidadehistoria/simpleark/releases/tag/ojs-3.5-v2.0.0.0) | [TAR.GZ](https://github.com/realidadehistoria/simpleark/releases/download/ojs-3.5-v2.0.0.0/ojs-3.5-simplearkpubid.tar.gz) |
| OMP 3.5.x | 2.0.0.0 | [Código-fonte](https://github.com/realidadehistoria/simpleark/tree/omp-3.5) | [Release](https://github.com/realidadehistoria/simpleark/releases/tag/omp-3.5-v2.0.0.0) | [TAR.GZ](https://github.com/realidadehistoria/simpleark/releases/download/omp-3.5-v2.0.0.0/omp-3.5-simplearkpubid.tar.gz) |
| OPS 3.5.x | 2.0.0.0 | [Código-fonte](https://github.com/realidadehistoria/simpleark/tree/ops-3.5) | [Release](https://github.com/realidadehistoria/simpleark/releases/tag/ops-3.5-v2.0.0.0) | [TAR.GZ](https://github.com/realidadehistoria/simpleark/releases/download/ops-3.5-v2.0.0.0/ops-3.5-simplearkpubid.tar.gz) |
| Simple ARK PHP (aplicativo autônomo) | 2.0.0.0 | [Código-fonte](https://github.com/realidadehistoria/simpleark/tree/simpleark-php) | [Release](https://github.com/realidadehistoria/simpleark/releases/tag/simpleark-php-v2.0.0.0) | [ZIP](https://github.com/realidadehistoria/simpleark/releases/download/simpleark-php-v2.0.0.0/simpleark-2.0.0.0.zip) |
| OJS 3.4.x | 1.1.0.0 | [Código-fonte](https://github.com/realidadehistoria/simpleark/tree/ojs-3.4) | [Release](https://github.com/realidadehistoria/simpleark/releases/tag/ojs-3.4-v1.1.0.0) | [TAR.GZ](https://github.com/realidadehistoria/simpleark/releases/download/ojs-3.4-v1.1.0.0/ojs-3.4-simplearkpubid.tar.gz) |
| OJS 3.3.x | 1.0.0.3 | [Código-fonte](https://github.com/realidadehistoria/simpleark/tree/ojs-3.3) | [Release](https://github.com/realidadehistoria/simpleark/releases/tag/ojs-3.3-v1.0.0.3) | [TAR.GZ](https://github.com/realidadehistoria/simpleark/releases/download/ojs-3.3-v1.0.0.3/ojs-3.3-simplearkpubid.tar.gz) |
| OJS 3.2.x | 1.0.0.2 | [Código-fonte](https://github.com/realidadehistoria/simpleark/tree/ojs-3.2) | [Release](https://github.com/realidadehistoria/simpleark/releases/tag/ojs-3.2-v1.0.0.2) | [TAR.GZ](https://github.com/realidadehistoria/simpleark/releases/download/ojs-3.2-v1.0.0.2/ojs-3.2-simplearkpubid.tar.gz) |
| OJS 3.1.x | 1.0.0.1 | [Código-fonte](https://github.com/realidadehistoria/simpleark/tree/ojs-3.1) | [Release](https://github.com/realidadehistoria/simpleark/releases/tag/ojs-3.1-v1.0.0.1) | [ZIP](https://github.com/realidadehistoria/simpleark/releases/download/ojs-3.1-v1.0.0.1/simpleark-ojs-3.1-v1.0.0.1.zip) |
| OJS 3.0.x | 1.0.0.0 | [Código-fonte](https://github.com/realidadehistoria/simpleark/tree/ojs-3.0) | [Release](https://github.com/realidadehistoria/simpleark/releases/tag/ojs-3.0-v1.0.0.0) | [ZIP](https://github.com/realidadehistoria/simpleark/releases/download/ojs-3.0-v1.0.0.0/simpleark-ojs-3.0-v1.0.0.0.zip) |
| OJS 2.4.x | 0.1.0.0 | [Código-fonte](https://github.com/realidadehistoria/simpleark/tree/ojs-2.4) | [Release](https://github.com/realidadehistoria/simpleark/releases/tag/ojs-2-v0.1.0.0) | [ZIP](https://github.com/realidadehistoria/simpleark/releases/download/ojs-2-v0.1.0.0/simpleark-ojs-2-v0.1.0.0.zip) |

**Todas as versões publicadas no GitHub:** https://github.com/realidadehistoria/simpleark/releases

### Distribuição e preservação por meio do Zenodo

Todos os pacotes das versões publicadas, incluindo seus códigos-fonte, também são distribuídos por meio do Zenodo para facilitar o acesso, a citação acadêmica e a preservação do software a longo prazo.

| Idioma | DOI |
|---|---|
| English | [10.5281/zenodo.25144671](https://doi.org/10.5281/zenodo.25144671) |
| Español | [10.5281/zenodo.25144679](https://doi.org/10.5281/zenodo.25144679) |
| Português | [10.5281/zenodo.25144632](https://doi.org/10.5281/zenodo.25144632) |


## Documentação e guias de uso

Para facilitar a implementação e a gestão autônoma de identificadores persistentes ARK, os seguintes guias estão disponíveis em acesso aberto no Zenodo:

- [Como solicitar um NAAN: guia prático para a implementação de identificadores persistentes ARK](https://doi.org/10.5281/zenodo.25306627).
- [Como instalar, configurar e usar o Simple ARK (PubID): manual para OJS, OMP e OPS](https://doi.org/10.5281/zenodo.25314224).



## Nota de esclarecimento sobre a numeração das versões do plugin para OJS

Todas as versões do plugin para OJS oferecem as mesmas capacidades tecnológicas e funcionalidades, tanto para a gestão dos identificadores quanto para seu uso público. A numeração atribuída a cada versão do plugin não corresponde a diferentes etapas de desenvolvimento nem representa diferenças em seu grau de maturidade tecnológica, uma vez que todas essas versões foram lançadas simultaneamente.

A numeração, compreendida entre as versões 0.1.0.0 e 2.0.0.0, decorre exclusivamente de uma decisão técnica destinada a garantir que as revistas científicas possam atualizar o plugin diretamente pela interface de usuário do OJS ao migrarem para uma versão mais recente da plataforma, evitando que o sistema rejeite a atualização do plugin em razão de sua numeração.

Consequentemente, uma versão com numeração inferior não implica capacidades reduzidas, funcionalidades limitadas ou um estágio de desenvolvimento menos avançado. Todas essas distribuições são funcionalmente equivalentes e diferem apenas pelas adaptações técnicas necessárias para garantir a compatibilidade com as respectivas versões do OJS.

As versões com numeração superior a 2.0.0.0, por sua vez, corresponderão a etapas posteriores do desenvolvimento tecnológico do plugin e, portanto, poderão incorporar melhorias, novas funcionalidades ou ampliações de suas capacidades.

## Características técnicas

### Cunhagem e gestão

- Cunhagem autônoma de identificadores ARK.
- Atribuição manual de identificadores existentes.
- Cunhagem via API.
- Configuração de NAAN e NMA.
- Diferentes estilos de geração de identificadores.
- Identificadores alfanuméricos e numéricos.
- Geração com caracteres de verificação.
- Configuração de ombros (*shoulders*).
- Ombros diferenciados de acordo com as estruturas editoriais disponíveis em cada aplicativo.
- Controle de unicidade dos identificadores em toda a instalação.
- Atribuição individual e em massa.
- Reatribuição e exclusão controlada de identificadores.
- Compatibilidade com ARK-CAICYT.

### Objetos identificáveis

| Aplicativo | Objetos |
|---|---|
| OJS | Artigos e números |
| OMP | Livros e capítulos |
| OPS | Preprints |

As versões das publicações podem receber identificadores independentes quando a arquitetura nativa do aplicativo permite sua gestão.

### Resolução avançada

- Resolvedor local integrado.
- Resolução por meio de NMAs externos.
- Resolução delegada entre o Simple ARK e o Simple ARK (PubID).
- Compatibilidade com N2T e ARK-CAICYT.
- Compatibilidade com rotas históricas de resolução.
- Equivalência de hífens nos identificadores.
- Qualificadores de idioma, formato, componente e versão.
- Resolução de representações documentais locais e remotas.
- Combinação de qualificadores e inflexões.
- Recuperação progressiva de recursos ancestrais.
- Controle da disponibilidade pública dos recursos.
- Página de status do serviço.
- Respostas HTTP de acordo com o resultado da resolução.

### Qualificadores e inflexões

O Simple ARK permite solicitar representações específicas de um recurso e recuperar informações por meio da extensão de seu identificador.

| Exemplo de solicitação | Função |
|---|---|
| `ark:12345/a000001` | Recurso principal |
| `ark:12345/a000001.pdf` | Representação em PDF |
| `ark:12345/a000001.xml` | Representação em XML |
| `ark:12345/a000001.html` | Representação em HTML |
| `ark:12345/a000001.es` | Representação ou interface em espanhol |
| `ark:12345/a000001.en.pdf` | Representação em PDF em inglês |
| `ark:12345/a000001.guc.pdf` | Representação em PDF em wayuunaiki |
| `ark:12345/a000001.latest` | Versão mais recente |
| `ark:12345/a000001.first` | Primeira versão |
| `ark:12345/a000001.previous` | Versão anterior |
| `ark:12345/a000001.next` | Versão seguinte |
| `ark:12345/a000001?info` | Informações descritivas e bibliográficas |
| `ark:12345/a000001?erc` | Electronic Resource Citation |
| `ark:12345/a000001?erc-support` | Informações sobre o compromisso de persistência |
| `ark:12345/a000001?formats` | Formatos disponíveis |
| `ark:12345/a000001?languages` | Idiomas disponíveis |
| `ark:12345/a000001?versions` | Versões disponíveis |
| `ark:12345/a000001?partof` | Recurso superior |
| `ark:12345/a000001?all` | Inventário de informações e representações |

Os identificadores utilizados nesses exemplos são fictícios. A disponibilidade de cada qualificador e inflexão depende do tipo de recurso, de seus metadados e das capacidades nativas da plataforma.

### Informações bibliográficas e negociação de conteúdo

O serviço público `?info` fornece informações descritivas e bibliográficas com base nos metadados registrados nos aplicativos do PKP.

Admite negociação de conteúdo HTTP por meio do cabeçalho `Accept` e seleção explícita de formato por meio do parâmetro `format`.

| Formato | Tipo de conteúdo |
|---|---|
| HTML | `text/html` |
| JSON | `application/json` |
| CSL-JSON | `application/vnd.citationstyles.csl+json` |
| ERC | `text/plain` |
| RIS | `application/x-research-info-systems` |
| BibTeX | `application/x-bibtex` |

O parâmetro `format` tem prioridade sobre a negociação por meio de `Accept`. A negociação considera os valores de qualidade HTTP (`q`), utiliza o cabeçalho `Vary: Accept` e prevê a resposta HTTP 406 quando não há um formato aceitável.

Exemplos:

- `ark:12345/a000001?info&format=csl-json`
- `ark:12345/a000001?info&format=ris`
- `ark:12345/a000001?info&format=bibtex`

A disponibilidade de metadados bibliográficos estruturados estabelece as bases para a interoperabilidade com gerenciadores de referências bibliográficas e para o futuro desenvolvimento do ARK for Zotero.

### Citação acadêmica

- Inclusão do ARK nas referências bibliográficas.
- Configuração de referências com ARK ou com ARK e DOI.
- Integração com Citation Style Language (CSL) nas plataformas compatíveis.
- Integração com os formatos nativos de citação do OJS 3.0.
- Exportação de metadados para gerenciadores de referências bibliográficas.
- Geração de referências bibliográficas básicas por meio do serviço de informações.

A integração com CSL reutiliza os componentes bibliográficos disponíveis no PKP. O OJS 2 permite a geração de citações por meio das inflexões do Simple ARK; a integração com seus formatos nativos permanece pendente.

### APIs e interoperabilidade

O Simple ARK (PubID) dispõe de duas interfaces de comunicação:

| API | Função |
|---|---|
| Simple ARK | Comunicação com o aplicativo autônomo para a cunhagem de identificadores e a gestão de vinculações. |
| JATS Studio | Consulta e solicitação de identificadores ARK a partir do ambiente de produção editorial. |

As APIs utilizam mecanismos de autenticação por tokens e controles de acesso por contexto editorial.

### Exportação e portabilidade

Todas as distribuições do Simple ARK (PubID) incluem a exportação em TSV das vinculações públicas.

O arquivo contém três colunas separadas por tabulações:

| Identificador | Tipo de vinculação | URL canônica |
|---|---|---|
| ARK atribuído | z OJS | Endereço público do recurso |

A exportação facilita a migração entre plataformas, a preservação das vinculações e a importação de registros em resolvedores externos.

## Arquitetura e integração com o PKP

O Simple ARK (PubID) utiliza a categoria nativa de plugins de identificadores públicos do PKP.

Os identificadores são armazenados por meio da propriedade `pub-id::ark` nas estruturas de metadados correspondentes a cada geração dos aplicativos.

A implementação contempla:

- Isolamento da configuração por contexto editorial.
- Reutilização dos objetos e metadados nativos do PKP.
- Adaptação às diferentes camadas de acesso a bancos de dados.
- Compatibilidade com as gerações correspondentes do Smarty.
- Internacionalização por meio dos mecanismos nativos de cada plataforma.
- Controles de permissões e proteção das operações administrativas.
- Compatibilidade com as restrições de acesso às publicações.
- Funcionamento sem modificações no código-fonte do núcleo dos aplicativos do PKP.

## Validação funcional

O desenvolvimento abrange testes estáticos, testes de componentes, verificações de armazenamento e validação funcional em instalações operacionais.

As principais áreas de validação foram:

| Área | Testes |
|---|---|
| Instalação | Instalação, habilitação e configuração do plugin |
| Armazenamento | Registro e recuperação de identificadores por meio dos metadados nativos |
| Cunhagem | Geração local, atribuição manual e geração via API |
| Unicidade | Detecção de identificadores duplicados |
| Operações em massa | Atribuição, reatribuição e exclusão |
| Resolução | Resolução local, externa, histórica e delegada |
| Qualificadores | Idiomas, formatos, componentes e versões, quando aplicável |
| Inflexões | Consultas informativas e bibliográficas |
| Representações | Composições finais locais e remotas |
| Acesso | Restrições de visibilidade e isolamento entre contextos |
| Citação | Geração de referências com ARK |
| Interoperabilidade | APIs com o Simple ARK e o JATS Studio |
| Portabilidade | Exportação em TSV |
| ARK-CAICYT | Atribuição e resolução de identificadores compatíveis |

A integração com ARK-CAICYT foi validada em todas as versões e em todos os aplicativos do PKP contemplados. CSL-JSON e RIS também foram testados.

O alcance dos testes depende das funcionalidades disponíveis em cada plataforma. Nossos recursos limitados não permitem declarar a realização de uma auditoria integral de segurança nem a certificação de todas as combinações possíveis. Cada editor ou editora deve realizar os testes necessários no momento da instalação.

## Instalação

Selecione a distribuição correspondente à versão de seu aplicativo do PKP e instale o pacote por meio da interface de administração de plugins.

As seguintes famílias de versões do OJS exigem dois plugins instaláveis:

| Plataforma | PubID | Roteador |
|---|---|---|
| OJS 3.1.x | Obrigatório | Obrigatório |
| OJS 3.0.x | Obrigatório | Obrigatório |
| OJS 2.x | Obrigatório | Obrigatório |

Os dois plugins são distribuídos em conjunto e instalados de forma independente em suas respectivas categorias:

- `plugins/pubIds/simplearkpubid/`
- `plugins/generic/simplearkroutebridge/`

A distribuição para OJS 2.x inclui também uma instrução SQL para a recuperação do registro de ambos os plugins na tabela `versions`. Sua utilização é reservada a instalações que apresentem problemas no registro dos plugins. É necessária uma cópia de segurança prévia.

## Compatibilidade retroativa

As distribuições destinadas a plataformas antigas têm como objetivo facilitar a identificação persistente das publicações existentes, a continuidade de suas vinculações e sua futura migração tecnológica.

As versões antigas do OJS e do PHP podem apresentar vulnerabilidades de segurança devido ao encerramento de seus ciclos de manutenção. Recomenda-se atualizar as plataformas quando houver condições técnicas e financeiras para isso. Em casos extremos, o uso do Simple ARK (PubID) em instalações antigas do OJS pode ser útil para exportar um arquivo TSV com todos os identificadores ARK e suas vinculações, permitindo redirecionar as rotas perdidas durante as migrações.

## Desenvolvimento futuro no âmbito do projeto Simple ARK

- Histórico de identificadores e vinculações.
- Gestão de registros retirados de publicação.
- ARK for Zotero.
- Ampliação dos testes de interoperabilidade bibliográfica.
- Adaptação às futuras gerações dos aplicativos do PKP.

## Autoria e desenvolvimento

**Autor e desenvolvedor:** Ismael Cáceres-Correa.

**Titular dos direitos autorais dos desenvolvimentos próprios:** Ismael Cáceres-Correa.

**Organização:** Sociedad Realidad e Historia, Concepción, Chile.

**Repositório:** https://github.com/realidadehistoria/simpleark

As condições de distribuição e reutilização são estabelecidas nas licenças que acompanham cada componente do projeto.

## Recursos de referência

- ARK Alliance: https://arks.org/
- Name-to-Thing Resolver (N2T): https://n2t.net/
- ARK-CAICYT: https://id.caicyt.gov.ar/index.php/
- Public Knowledge Project: https://pkp.sfu.ca/
- Citation Style Language: https://citationstyles.org/


## Declaração de transparência sobre o uso de inteligência artificial generativa

O Simple ARK é um projeto concebido e dirigido por Ismael Cáceres-Correa, professor de História e Geografia, licenciado em Educação, que também atua na gestão editorial de revistas científicas e cuja formação profissional não pertence à área da engenharia da computação. Considera-se importante declarar essa condição por razões de honestidade e transparência, mas também para demonstrar que é possível desenvolver projetos tecnológicos independentes aproveitando as possibilidades oferecidas pelas tecnologias de nosso tempo.

O desenvolvimento do projeto foi realizado com o auxílio de ferramentas de inteligência artificial generativa, principalmente o ChatGPT, da OpenAI, mediante um processo iterativo de concepção, implementação, experimentação, avaliação e correção. Os primeiros trabalhos de desenvolvimento documentados remontam a 5 de novembro de 2024. Durante 2025, o projeto adotou sua denominação atual e, desde esse mesmo ano, o software tem sido utilizado em ambientes de produção de quatro revistas científico-acadêmicas. A primeira distribuição pública do Simple ARK ocorreu em 13 de dezembro de 2026.

### Participação da inteligência artificial

- **Concepção e design:** auxílio na avaliação das propostas do autor, na exploração de alternativas técnicas e na definição de soluções computacionais.
- **Pesquisa documental:** análise de documentação técnica, especificações do ARK e estruturas dos aplicativos do PKP.
- **Desenvolvimento de software:** geração e modificação de código-fonte, adaptação a diferentes ambientes tecnológicos, identificação de erros e propostas de otimização.
- **Avaliação:** auxílio na elaboração de testes, na análise de resultados, na identificação de limitações e na formulação de soluções.
- **Documentação:** auxílio na redação, revisão, organização e tradução da documentação técnica.

### Autoria intelectual e participação humana

A concepção do projeto, a identificação das necessidades que motivaram seu desenvolvimento, sua fundamentação social, a definição de seus objetivos, os requisitos funcionais e as decisões sobre o comportamento do software são de autoria humana e correspondem às contribuições de seu autor.

O conhecimento adquirido por meio da experiência na gestão editorial e do uso cotidiano dos aplicativos do PKP orientou o desenvolvimento do Simple ARK. As propostas geradas mediante inteligência artificial foram submetidas a processos iterativos de avaliação, aceitação, modificação ou rejeição, de acordo com os objetivos e critérios estabelecidos pelo autor.

O autor estudou a documentação técnica, dedicando especial atenção às licenças de software, às condições de compatibilidade entre plataformas, às especificações do ARK e aos mecanismos de segurança das instalações. Identificou contradições, questionou propostas técnicas e apresentou alternativas quando a inteligência artificial sugeriu desenvolvimentos desnecessariamente complexos para situações que poderiam ser solucionadas por meio de tecnologias e procedimentos mais simples.

Os testes funcionais em instalações operacionais foram realizados pelo autor, que avaliou os resultados, identificou problemas, solicitou as correções necessárias e determinou a aceitação das diferentes versões e sua aptidão para a distribuição pública.

### Responsabilidade

O autor assume a responsabilidade pelas decisões tomadas durante o desenvolvimento, pelas funcionalidades incorporadas e pela publicação do software. Reconhece-se expressamente a participação da inteligência artificial na produção do código-fonte e da documentação, respeitando-se também a autoria e as licenças dos componentes de terceiros incorporados ao projeto.

Esta declaração inspira-se no Modelo de Declaração de Transparência sobre o Uso de Inteligência Artificial (AITD) v1.1 de Santamarina, Authier e Sohail (2026), adaptado ao contexto do desenvolvimento de software.

https://doi.org/10.5281/zenodo.18601557
