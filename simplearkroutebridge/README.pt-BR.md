# Simple ARK (PubID roteador) — OJS 2.x

[![Español](https://img.shields.io/badge/Espa%C3%B1ol-57606a)](README.md) [![English](https://img.shields.io/badge/English-57606a)](README.en.md) [![Português](https://img.shields.io/badge/Portugu%C3%AAs-0969da)](README.pt-BR.md)

**Extensão necessária e dependente do Simple ARK (PubID) para OJS 2.x.**

**Versão:** 0.1.0.0 · **Testado no OJS 2.4.8-5 com PHP 5.6.**

O roteador carrega o PubID nativo a tempo de atender às suas rotas públicas no OJS 2. Não possui utilidade autônoma nem gerencia identificadores, configurações ou API próprios.

## Instalação

Baixe e descompacte `simpleark-ojs-2-v0.1.0.0.zip` na [Release](https://github.com/realidadehistoria/simpleark/releases/tag/ojs-2-v0.1.0.0). Instale os dois módulos `.tar.gz` separadamente pelo gerenciador de plugins do OJS.

O roteador é instalado em `plugins/generic/simplearkroutebridge/`. Seu carregamento é automático, no nível do site. **Não requer ativação ou configuração independente.** Habilite o PubID em cada revista pertinente. O roteador respeita essa habilitação e delega as solicitações ao PubID.

Se faltarem registros de instalação em `versions`, consulte o [procedimento de recuperação](../simplearkpubid/README.pt-BR.md#recuperação-do-registro-de-instalação). O ZIP inclui [simpleark-ojs2-registro-versiones.sql](https://github.com/realidadehistoria/simpleark/blob/ojs-2-v0.1.0.0/simpleark-ojs2-registro-versiones.sql). Faça uma cópia de segurança previamente.

## Autoria e licença

Copyright © 2026 Ismael Cáceres-Correa, autor e titular dos direitos do código próprio. Sociedad Realidad e Historia, Concepción, Chile.

[GNU GPL versão 2 exclusivamente (GPL-2.0-only)](LICENSE). [Repositório Simple ARK](https://github.com/realidadehistoria/simpleark).
