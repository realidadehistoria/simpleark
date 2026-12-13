# Simple ARK (PubID) — OJS 3.3.x

[![Español](https://img.shields.io/badge/Espa%C3%B1ol-57606a)](README.md) [![English](https://img.shields.io/badge/English-57606a)](README.en.md) [![Português](https://img.shields.io/badge/Portugu%C3%AAs-0969da)](README.pt-BR.md)

**Plugin de identificadores persistentes ARK para Open Journal Systems (OJS) 3.3.x.**

**Versão:** 1.0.0.3

| OJS testado | PHP |
|---|---|
| 3.3.0-15 | 7.4 |
| 3.3.0-22 | 8.4 |

Projeto desenvolvido por Ismael Cáceres-Correa, no âmbito da Sociedad Realidad e Historia, Concepción, Chile.

## Apresentação

O Simple ARK (PubID) facilita a adoção de identificadores persistentes ARK em revistas científicas, com atenção especial às equipes editoriais que dispõem de recursos limitados. Esta distribuição permite gerenciar os ARKs das publicações no OJS 3.3, preservar sua identidade e transferir suas vinculações durante futuras migrações tecnológicas. A validação com PHP 7.4 e 8.4 facilita o uso em instalações que mudaram de ambiente PHP sem atualizar o OJS.

## Funcionalidades

- Cunhagem local, atribuição manual e cunhagem por meio da API do Simple ARK.
- ARKs para artigos, edições e versões editoriais; configuração de NAAN, NMA, ombros (*shoulders*) por seção e para edições, estilos de cunhagem e caracteres de controle.
- Controle de unicidade em toda a instalação, detecção de conflitos preexistentes e configuração por revista.
- Atribuição, reatribuição e exclusão individual e em lote; integração com os formulários nativos de identificadores.
- Resolvedor local integrado e resolução delegada; qualificadores de idioma, formato, componente e versão; representações locais e remotas conforme a disponibilidade.
- Equivalência de hífens nos nomes ARK e recuperação de rotas históricas explícitas de ARK, sem interferir em outros identificadores públicos.
- Inflexões `?`, `??`, `?erc`, `?erc-support`, `?info`, `?cite`, `?formats`, `?languages`, `?versions`, `?partof` e `?all`.
- Metadados ERC, consulta aos compromissos de persistência do NAAN e negociação de conteúdo HTTP em `?info`: HTML, JSON, CSL-JSON, RIS, BibTeX e ERC, conforme a disponibilidade.
- Integração com Citation Style Language (CSL) quando seu plugin está habilitado; citações com ARK ou com ARK e DOI.
- Bloco opcional de ajuda sobre o uso avançado de ARK, disponível em temas que exibem a barra lateral nativa.
- Compatibilidade com N2T e ARK-CAICYT.
- Integração via API com o Simple ARK (protocolo 2) e API do PubID para o JATS Studio, com autenticação por tokens.
- Exportação TSV de vinculações públicas: ARK, `z OJS` e URL canônica.
- Extensão de `?info` por meio do gancho `SimpleARK::info`, contrato 1. Consulte [INFO-EXTENSION-HOOK.md](INFO-EXTENSION-HOOK.md).

## Instalação

1. Baixe [ojs-3.3-simplearkpubid.tar.gz](https://github.com/realidadehistoria/simpleark/releases/download/ojs-3.3-v1.0.0.3/ojs-3.3-simplearkpubid.tar.gz) na [página da versão](https://github.com/realidadehistoria/simpleark/releases/tag/ojs-3.3-v1.0.0.3).
2. Instale o pacote pelo gerenciador de plugins do OJS. O diretório do módulo é `plugins/pubIds/simplearkpubid/`.
3. Habilite o Simple ARK (PubID) em cada revista que o utilizará e configure o prefixo ARK e a NMA.

O resolvedor está integrado ao PubID; esta distribuição não requer o módulo complementar de roteamento.

Requisitos: OJS 3.3.x, PHP 7.4 ou superior, PDO com o driver de banco de dados correspondente, OpenSSL com AES-256-GCM e um `files_dir` privado com permissão de escrita. A integração via API requer HTTPS; as solicitações de saída utilizam cURL com verificação de certificados e fixação de IP.

## Arquitetura

Utiliza os metadados nativos `pub-id::ark`, as versões editoriais e as composições finais do OJS. Utiliza a conexão nativa do Illuminate no OJS e bloqueios de banco de dados para controlar a unicidade das atribuições. Não requer alterações no núcleo nem novas tabelas.

## Compatibilidade retroativa

O PHP 7.4 encerrou seu ciclo de manutenção. Recomenda-se a atualização quando houver condições técnicas e econômicas. A exportação TSV permite preservar as vinculações durante uma migração.

## Autoria e licença

Copyright © 2026 Ismael Cáceres-Correa, autor e titular dos direitos do código próprio.

[GNU Affero General Public License versão 3 exclusivamente (AGPL-3.0-only)](LICENSE). Os componentes de terceiros mantêm suas licenças originais, incluindo os avisos GPLv3 do PKP e os dados linguísticos derivados de iso-codes (LGPL-2.1-or-later). Consulte [LICENSING.md](LICENSING.md) e [ATTRIBUTION.md](ATTRIBUTION.md).

## Referências

- [ARK Alliance](https://arks.org/)
- [N2T](https://n2t.net/)
- [ARK-CAICYT](https://id.caicyt.gov.ar/index.php)
- [Public Knowledge Project](https://pkp.sfu.ca/)
- [Simple ARK](https://github.com/realidadehistoria/simpleark)
