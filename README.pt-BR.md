# Simple ARK (PubID) — OJS 3.5.x

[![Español](https://img.shields.io/badge/Espa%C3%B1ol-57606a)](README.md) [![English](https://img.shields.io/badge/English-57606a)](README.en.md) [![Português](https://img.shields.io/badge/Portugu%C3%AAs-0969da)](README.pt-BR.md)

**Plugin de identificadores persistentes ARK para Open Journal Systems (OJS) 3.5.x.**

**Versão:** 2.0.0.0

| OJS testado | PHP |
|---|---|
| 3.5.0-5 | 8.4 |
| 3.5.0-6 | 8.4 |
| 3.5.0-7 | 8.4 |

Projeto desenvolvido por Ismael Cáceres-Correa, no âmbito da Sociedad Realidad e Historia, Concepción, Chile.

## Apresentação

O Simple ARK (PubID) facilita a adoção de identificadores persistentes ARK em revistas científicas, com atenção especial às equipes editoriais que dispõem de recursos limitados. Esta distribuição permite gerenciar os ARKs das publicações no OJS 3.5, preservar sua identidade e transferir suas vinculações durante futuras migrações tecnológicas.

## Funcionalidades

- Cunhagem local, atribuição manual e cunhagem por meio da API do Simple ARK.
- ARKs para artigos, edições e versões editoriais; configuração de NAAN, NMA, ombros (*shoulders*) por seção e para edições, estilos de cunhagem e caracteres de controle.
- Controle de unicidade em toda a instalação, detecção de conflitos preexistentes e configuração por revista.
- Atribuição, reatribuição e exclusão individual e em lote; integração com os formulários nativos de identificadores.
- Resolvedor local integrado e resolução delegada; qualificadores de idioma, formato, componente e versão; representações locais e remotas conforme a disponibilidade.
- Equivalência de hífens não significativos nos nomes ARK e recuperação de rotas históricas explícitas de ARK, sem interferir em outros identificadores públicos.
- Inflexões `?`, `??`, `?erc`, `?erc-support`, `?info`, `?cite`, `?formats`, `?languages`, `?versions`, `?partof` e `?all`.
- Metadados ERC, consulta aos compromissos de persistência do NAAN e negociação de conteúdo HTTP em `?info`: HTML, JSON, CSL-JSON, RIS, BibTeX e ERC, conforme a disponibilidade.
- Integração com Citation Style Language (CSL) quando seu plugin está habilitado; citações com ARK ou com ARK e DOI.
- Bloco opcional de ajuda sobre o uso avançado de ARK, disponível em temas que exibem a barra lateral nativa.
- Compatibilidade com N2T e ARK-CAICYT.
- Integração via API com o Simple ARK (protocolo 2) e API do PubID para o JATS Studio, com autenticação por tokens.
- Exportação TSV de vinculações públicas: ARK, `z OJS` e URL canônica.
- Extensão de `?info` por meio do gancho `SimpleARK::info`, contrato 1, que permite a outros plugins enriquecer as respostas HTML e JSON ampliado. Consulte [INFO-EXTENSION-HOOK.md](INFO-EXTENSION-HOOK.md).

## Instalação

1. Baixe [ojs-3.5-simplearkpubid.tar.gz](https://github.com/realidadehistoria/simpleark/releases/download/ojs-3.5-v2.0.0.0/ojs-3.5-simplearkpubid.tar.gz) na [página da versão](https://github.com/realidadehistoria/simpleark/releases/tag/ojs-3.5-v2.0.0.0).
2. Instale o pacote pelo gerenciador de plugins do OJS. O diretório do módulo é `plugins/pubIds/simplearkpubid/`.
3. Habilite o Simple ARK (PubID) em cada revista que o utilizará e configure o prefixo ARK e a NMA.

O resolvedor está integrado ao PubID; esta distribuição não requer o módulo complementar de roteamento.

Requisitos: OJS 3.5.x e PDO com o driver de banco de dados correspondente (MySQL/MariaDB ou PostgreSQL). A integração via API requer HTTPS e um `files_dir` privado com permissão de escrita; a conexão de saída utiliza OpenSSL com AES-256-GCM e cURL com verificação de certificados e fixação de IP.

Se uma instalação de testes tiver uma versão de desenvolvimento registrada superior a 2.0.0.0, revise o registro de versão antes da atualização, após realizar uma cópia de segurança e preservando as configurações e os identificadores existentes.

## Arquitetura

Utiliza os metadados nativos `pub-id::ark`, as versões editoriais e as composições finais do OJS. Utiliza a conexão nativa do Illuminate no OJS e bloqueios de banco de dados para controlar a unicidade das atribuições. Não requer alterações no núcleo nem novas tabelas.

## Compatibilidade retroativa

Recomenda-se manter o OJS e o PHP atualizados quando houver condições técnicas e econômicas. A exportação TSV permite preservar as vinculações durante uma migração.

## Autoria e licença

Copyright © 2026 Ismael Cáceres-Correa, autor e titular dos direitos do código próprio.

[GNU Affero General Public License versão 3 exclusivamente (AGPL-3.0-only)](LICENSE). Os componentes de terceiros mantêm suas licenças originais, incluindo os avisos GPLv3 do PKP e os dados linguísticos derivados de iso-codes (LGPL-2.1-or-later). Consulte [LICENSING.md](LICENSING.md) e [ATTRIBUTION.md](ATTRIBUTION.md).

## Referências

- [ARK Alliance](https://arks.org/)
- [N2T](https://n2t.net/)
- [ARK-CAICYT](https://id.caicyt.gov.ar/index.php)
- [Public Knowledge Project](https://pkp.sfu.ca/)
- [Simple ARK](https://github.com/realidadehistoria/simpleark)
