# Simple ARK (PubID roteador) — OJS 3.0.x

[![Español](https://img.shields.io/badge/Espa%C3%B1ol-57606a)](README.md) [![English](https://img.shields.io/badge/English-57606a)](README.en.md) [![Português](https://img.shields.io/badge/Portugu%C3%AAs-0969da)](README.pt-BR.md)

**Extensão necessária e dependente do Simple ARK (PubID) para o OJS 3.0.x.**

**Versão:** 1.0.0.0 · **Testado no OJS 3.0.2 com PHP 5.6.**

O roteador carrega o plugin PubID nativo antes que o OJS selecione o controlador da página, permitindo atender às suas rotas públicas. Não possui funções autônomas de cunhagem, configuração ou API.

## Instalação

Baixe e descompacte [simpleark-ojs-3.0-v1.0.0.0.zip](https://github.com/realidadehistoria/simpleark/releases/tag/ojs-3.0-v1.0.0.0) e instale separadamente os dois módulos `.tar.gz` pelo gerenciador de plugins do OJS. Instale o roteador em `plugins/generic/simplearkroutebridge/` e o PubID em `plugins/pubIds/simplearkpubid/`.

**Não requer ativação nem configuração independente.** É carregado automaticamente no nível do site e respeita a habilitação do PubID em cada revista. Consulte a [documentação do PubID](../simplearkpubid/README.pt-BR.md).

## Autoria e licença

Copyright © 2026 Ismael Cáceres-Correa, autor e titular do código próprio. Sociedad Realidad e Historia, Concepción, Chile.

[GNU GPL v2 exclusivamente (GPL-2.0-only)](LICENSE). [Avisos de licença](LICENSING.md).
