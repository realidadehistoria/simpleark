# Simple ARK

[![Español](https://img.shields.io/badge/Espa%C3%B1ol-57606a?style=for-the-badge)](./README.md) [![English](https://img.shields.io/badge/English-57606a?style=for-the-badge)](./README.en.md) [![Português](https://img.shields.io/badge/Portugu%C3%AAs-0969da?style=for-the-badge)](./README.pt-BR.md)

**Aplicativo autônomo para a cunhagem, a gestão, a vinculação e a resolução de identificadores persistentes ARK.**

![Versão](https://img.shields.io/badge/vers%C3%A3o-2.0.0.0-0969da) ![PHP](https://img.shields.io/badge/PHP%20testado-8.4-777bb4) ![SQLite](https://img.shields.io/badge/banco%20de%20dados-SQLite-003b57) [![Licença](https://img.shields.io/badge/licen%C3%A7a-AGPL--3.0--only-16803c)](./LICENSE)

Projeto desenvolvido por Ismael Cáceres-Correa, no âmbito da Sociedad Realidad e Historia, Concepción, Chile.

## Apresentação

Simple ARK é um aplicativo web de software livre desenvolvido em PHP e SQLite para a gestão autônoma de identificadores persistentes ARK (Archival Resource Key). Permite cunhar identificadores, associá-los a recursos digitais, gerenciar suas vinculações e oferecer serviços públicos de resolução e informação descritiva.

O projeto fundamenta-se nos princípios de justiça tecnológica, autonomia e interoperabilidade. Destina-se a revistas científicas, editoras acadêmicas, bibliotecas, arquivos, museus, repositórios e projetos de publicação ou preservação digital, especialmente a instituições com recursos financeiros, humanos e tecnológicos limitados. Pode ser utilizado com diferentes sistemas de gerenciamento de conteúdo e com sites estáticos. A instituição gerencia sua infraestrutura de identificação persistente por meio do Simple ARK, independentemente da tecnologia utilizada para hospedar os recursos identificados.

## Características técnicas

- Cunhagem individual e em lote de ARK, com seleção de ombros (*shoulders*).
- Esquemas de cunhagem sequencial e aleatória, nomes numéricos e alfanuméricos e esquemas com caracteres de controle.
- Configuração do NAAN e das formas `ark:NAAN/name` e `ark:/NAAN/name`.
- Controle de unicidade e reserva de nomes previamente registrados.
- Gestão dos identificadores emitidos e de suas vinculações.
- Resolvedor público com vinculações individuais e regras de redirecionamento por NAAN ou por NAAN e ombro.
- Vinculação de representações por meio de qualificadores registrados.
- Metadados ERC e inflexões `?`, `?erc`, `??` e `?erc-support`.
- Delegação de solicitações ao Simple ARK (PubID).
- API HTTP com autenticação por tokens e permissões por cliente.
- Importação de vinculações por meio de arquivos TSV.
- Página de status do serviço e interface em espanhol, inglês, português, francês e árabe.

## Requisitos e instalação

| Componente | Requisito |
|---|---|
| Servidor | Hospedagem web com execução de PHP e suporte a `PATH_INFO` para as URLs diretas do resolvedor |
| PHP | 8.0 ou superior |
| Banco de dados | SQLite por meio de PDO (`pdo_sqlite`) |
| Sessões | Sessões PHP habilitadas |
| Armazenamento | Diretório privado com permissões de gravação para o banco de dados |
| Rede | HTTPS para a API e acesso HTTPS ao registro de autoridades NAAN para consultar compromissos de persistência |

**Testado em PHP 8.4.** Recomenda-se utilizar um ambiente que receba atualizações de segurança.

1. Baixe o pacote da versão correspondente em [Releases](https://github.com/realidadehistoria/simpleark/releases) e extraia o diretório `simpleark` em sua hospedagem web.
2. Abra `install.php` no navegador e defina as credenciais administrativas.
3. Acesse o aplicativo e configure o NAAN, o esquema de cunhagem e os ombros na página de configuração.
4. Verifique a resolução pública e os serviços que serão utilizados antes de colocar a instalação em produção.

O instalador gera `config.php`, `installed.flag` e o banco SQLite. O banco de dados deve permanecer fora de todos os diretórios acessíveis publicamente. Caso seja necessário definir outro local, utilize um caminho absoluto privado em `db_path`. Para atualizar uma instalação existente, consulte [ACTUALIZACION.md](./ACTUALIZACION.md) e preserve a configuração e o banco de dados.

## Cunhagem e vinculações

Para cunhar identificadores, configure um NAAN (Name Assigning Authority Number) que você esteja autorizado a utilizar. A obtenção de um NAAN é gratuita; consulte a [ARK Alliance](https://arks.org/).

O aplicativo permite selecionar o esquema de cunhagem e, quando aplicável, um ombro. Por exemplo, em `ark:12345/br7123456`, `12345` representa o NAAN e `br7` representa o ombro. O ombro integra o nome atribuído.

As vinculações associam os identificadores às URLs dos recursos e de suas representações. Podem ser registradas individualmente ou importadas em lote. Um ARK emitido pode ser mantido sem vinculação até que seu recurso esteja disponível.

## Resolução

O ponto de acesso público é `resolver/index.php`. Por exemplo:

```text
https://example.org/simpleark/resolver/index.php/ark:12345/br7123456
```

As regras de redirecionamento permitem gerenciar destinos por NAAN ou por NAAN e ombro. As vinculações individuais permitem associar um identificador a um destino específico. Em ARK, a barra `/` expressa uma relação hierárquica com um componente, enquanto o ponto `.` expressa uma variante. As representações disponíveis dependem das vinculações e do sistema responsável pelos recursos.

## Metadados ERC e inflexões

A opção **Metadados ERC** permite registrar informações descritivas por ARK, independentemente de o recurso já possuir uma URL vinculada.

| Campo ERC | Conteúdo |
|---|---|
| `who` | Pessoa ou entidade responsável pelo recurso |
| `what` | Título ou descrição do recurso |
| `when` | Data associada ao recurso |
| `where` | ARK do recurso, gerado automaticamente |

Exemplo de Electronic Resource Citation (ERC):

```text
erc:
who: Arquivo Histórico Comunitário
what: Memória da comunidade
when: 2026
where: ark:12345/br7123456
```

| Solicitação | Resposta do resolvedor autônomo |
|---|---|
| `ark:12345/br7123456?` | Metadados ERC em texto simples |
| `ark:12345/br7123456?erc` | Metadados ERC em texto simples |
| `ark:12345/br7123456??` | ERC e informações sobre o compromisso de persistência |
| `ark:12345/br7123456?erc-support` | ERC e informações sobre o compromisso de persistência |

Os serviços ERC locais estão disponíveis para os ARK registrados que atendem às condições de disponibilidade do resolvedor. Os campos vazios são representados por `(:unav)`. As informações sobre compromissos de persistência são recuperadas do registro de autoridades NAAN, preservando seus valores e códigos e distinguindo um compromisso desconhecido de uma falha na consulta. Utiliza-se um cache privado temporário das políticas.

Quando um intermediário remove o sinal `?` final, utilize as inflexões nomeadas `?erc` e `?erc-support`.

## Integração com o Simple ARK (PubID)

Simple ARK pode prestar serviços de cunhagem e resolução a instalações do Open Journal Systems (OJS), Open Monograph Press (OMP) e Open Preprint Systems (OPS) por meio do Simple ARK (PubID).

Quando se aplica uma regra de delegação ao resolvedor do PubID (`/simpleark/resolve/`), Simple ARK encaminha a solicitação completa com os qualificadores e a inflexão solicitada. O PubID interpreta a solicitação utilizando os metadados e as estruturas editoriais da plataforma. Para redirecionamentos comuns, Simple ARK fornece seus próprios serviços ERC.

Consulte o [projeto geral](https://github.com/realidadehistoria/simpleark/tree/main) para conhecer as distribuições e os ambientes de teste dos plugins PKP.

## API

O ponto de acesso é `api/index.php`. A API utiliza solicitações HTTPS `POST` com corpo JSON, autenticação `Authorization: Bearer <token>` e protocolo 2. O cliente deve indicar o NAAN e a operação solicitada.

| Operação | Função |
|---|---|
| `check` | Verificar a conexão e consultar os recursos do serviço |
| `mint_v2` | Solicitar a cunhagem de um ARK |
| `import_bindings` | Importar vinculações |
| `sync` | Sincronizar vinculações conforme o protocolo do aplicativo |

É possível criar credenciais independentes por cliente, com modos de cunhagem ou resolução e controles de acesso. A administração permite revogar ou renovar credenciais. A operação legada `mint` está disponível para clientes que utilizam a autenticação legada. As operações em lote admitem até 500 registros por solicitação.

## Importação e portabilidade

A importação TSV permite incorporar vinculações públicas provenientes do Simple ARK (PubID) ou de outros sistemas que gerem arquivos com a estrutura correspondente. O arquivo contém três colunas separadas por tabulações:

| Identificador | Tipo de vinculação | URL de destino |
|---|---|---|
| ARK | `z OJS` | Endereço público do recurso |

Este exemplo reproduz o formato de exportação do PubID para OJS. A importação permite preservar as associações entre identificadores e recursos ao transferi-las para um resolvedor autônomo.

## Segurança e manutenção

- Utilize HTTPS e credenciais administrativas robustas.
- Mantenha o banco SQLite, os backups e os arquivos privados fora do acesso público.
- Proteja os tokens de API e revise as permissões dos clientes.
- Realize backups consistentes do SQLite e da configuração antes de atualizar o aplicativo.
- Verifique as vinculações e a resolução após qualquer migração.

## Autoria, licença e código-fonte

**Autor e desenvolvedor:** Ismael Cáceres-Correa.

**Titular dos direitos autorais dos desenvolvimentos próprios:** Ismael Cáceres-Correa.

**Organização:** Sociedad Realidad e Historia, Concepción, Chile.

O código próprio é distribuído sob a GNU Affero General Public License, exclusivamente na versão 3 (`AGPL-3.0-only`). Consulte [LICENSE](./LICENSE) e [LICENSING.md](./LICENSING.md). São preservadas as licenças e os avisos dos componentes de terceiros. As versões modificadas oferecidas como serviços de rede devem disponibilizar o código-fonte correspondente, conforme a seção 13 da AGPLv3.

**Versão:** 2.0.0.0 · Primeira versão pública.

**Repositório:** https://github.com/realidadehistoria/simpleark

**Branch:** `simpleark-php`.

## Recursos de referência

- ARK Alliance: https://arks.org/
- Name-to-Thing Resolver (N2T): https://n2t.net/
- ARK-CAICYT: https://ark.caicyt.gov.ar/
- Public Knowledge Project: https://pkp.sfu.ca/
- GNU AGPLv3: https://www.gnu.org/licenses/agpl-3.0.html

Os ARK e as URLs utilizados nos exemplos são fictícios.
