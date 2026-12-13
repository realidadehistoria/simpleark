# Simple ARK (PubID) — OJS 3.0.x

[![Español](https://img.shields.io/badge/Espa%C3%B1ol-57606a)](README.md) [![English](https://img.shields.io/badge/English-57606a)](README.en.md) [![Português](https://img.shields.io/badge/Portugu%C3%AAs-0969da)](README.pt-BR.md)

**Plugin de identificadores persistentes ARK para o Open Journal Systems (OJS) 3.0.x.**

**Versão:** 1.0.0.0 · **Testado no OJS 3.0.2 com PHP 5.6.**

Projeto desenvolvido por Ismael Cáceres-Correa, no âmbito da Sociedad Realidad e Historia, Concepción, Chile.

## Apresentação

Esta distribuição facilita a adoção de ARK por revistas científicas que utilizam o OJS 3.0, a preservação da identidade de suas publicações e a portabilidade dos vínculos durante futuras migrações de plataforma.

## Funcionalidades

- Cunhagem local, atribuição manual e cunhagem por meio da API do Simple ARK.
- ARK para artigos e números; configuração de NAAN, NMA, prefixos complementares (*shoulders*) por seção e para números, estilos de cunhagem e caracteres de controle.
- Controle de unicidade em toda a instalação, configuração por revista e operações individuais e em lote.
- Integração com os formulários nativos de atribuição de identificadores.
- Resolvedor local, resolução delegada, qualificadores de idioma, formato e componente, e inflexões informativas e bibliográficas.
- Metadados ERC e compromissos de persistência da autoridade NAAN; negociação de conteúdo de `?info` em HTML, JSON, CSL-JSON, RIS, BibTeX e ERC.
- Integração com os formatos nativos de citação do OJS: APA, ABNT, CBE, MLA, Turabian, BibTeX, RefWorks, EndNote, ProCite e Reference Manager. Citação com ARK ou ARK e DOI, conforme a configuração, sem alterar os metadados DOI armazenados.
- Compatibilidade com N2T e ARK-CAICYT.
- API do Simple ARK e API do PubID para o JATS Studio, com autenticação por tokens.
- Exportação TSV dos vínculos públicos: ARK, `z OJS` e URL canônica.

## Instalação

Baixe e descompacte [simpleark-ojs-3.0-v1.0.0.0.zip](https://github.com/realidadehistoria/simpleark/releases/tag/ojs-3.0-v1.0.0.0). Instale separadamente os dois módulos `.tar.gz` pelo gerenciador de plugins do OJS:

| Módulo | Caminho |
|---|---|
| Simple ARK (PubID) | `plugins/pubIds/simplearkpubid/` |
| Simple ARK (PubID roteador) | `plugins/generic/simplearkroutebridge/` |

O [roteador](../simplearkroutebridge/README.pt-BR.md) é uma extensão necessária e dependente do PubID, de carregamento automático, que dispensa ativação ou configuração independente. Habilite o PubID em cada revista que o utilize e configure o prefixo ARK e a NMA.

Não são necessárias alterações no núcleo do OJS nem novas tabelas no banco de dados. Requisitos: PHP 5.6, PDO com o driver de banco de dados correspondente (pdo_mysql para MySQL/MariaDB), OpenSSL com geração aleatória segura e `files_dir` privado e gravável. A API de saída requer cURL com HTTPS, TLS 1.2, verificação de certificados e fixação de IP.

## Compatibilidade retrospectiva

O OJS 3.0 e o PHP 5.6 chegaram ao fim de seus ciclos de manutenção. Recomenda-se atualizar quando houver condições para isso. A exportação TSV permite preservar os vínculos durante a migração.

## Autoria e licença

Copyright © 2026 Ismael Cáceres-Correa, autor e titular dos direitos do código próprio.

[GNU GPL v2 exclusivamente (GPL-2.0-only)](LICENSE). Os componentes de terceiros mantêm suas licenças originais; consulte [LICENSING.md](LICENSING.md) e [ATTRIBUTION.md](ATTRIBUTION.md).

## Referências

- [ARK Alliance](https://arks.org/)
- [N2T](https://n2t.net/)
- [ARK-CAICYT](https://id.caicyt.gov.ar/index.php)
- [Public Knowledge Project](https://pkp.sfu.ca/)
- [Simple ARK](https://github.com/realidadehistoria/simpleark)
