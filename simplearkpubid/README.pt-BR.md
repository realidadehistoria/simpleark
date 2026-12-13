# Simple ARK (PubID) — OJS 2.x

[![Español](https://img.shields.io/badge/Espa%C3%B1ol-57606a)](README.md) [![English](https://img.shields.io/badge/English-57606a)](README.en.md) [![Português](https://img.shields.io/badge/Portugu%C3%AAs-0969da)](README.pt-BR.md)

**Plugin de identificadores persistentes ARK para Open Journal Systems (OJS) 2.x.**

**Versão:** 0.1.0.0 · **Testado no OJS 2.4.8-5 com PHP 5.6.**

Projeto desenvolvido por Ismael Cáceres-Correa, no âmbito da Sociedad Realidad e Historia, Concepción, Chile.

## Apresentação

Esta distribuição facilita a adoção de ARK por revistas científicas que utilizam OJS 2 e precisam preservar a identidade de suas publicações e seus vínculos durante futuras migrações.

## Funcionalidades

- Cunhagem local, atribuição manual e cunhagem por meio da API do Simple ARK.
- Identificadores para artigos e números; prefixos de nome (*shoulders*) diferenciados por seção e para números, estilos de cunhagem e caracteres de verificação.
- Configuração de NAAN e NMA, controle de unicidade na instalação e configurações por revista.
- Atribuição individual por ID interno, operações em lote e administração na página de configuração do plugin.
- Resolvedor local, resolução delegada, qualificadores para idiomas, formatos e componentes disponíveis e inflexões informativas e bibliográficas.
- Metadados ERC, compromissos de persistência do NAAN e negociação de conteúdo por meio de `?info` (HTML, JSON, CSL-JSON, RIS, BibTeX e ERC).
- Citação por meio do resolvedor; acesso às composições finais por qualificadores do ARK do artigo.
- Integração com N2T e ARK-CAICYT.
- API do Simple ARK e API do PubID para o JATS Studio, com autenticação por tokens.
- Exportação TSV de vínculos públicos: ARK, `z OJS` e URL canônica.

A atribuição individual é realizada na página de configuração do plugin. Esta distribuição não integra a atribuição aos formulários editoriais nativos nem aos formatos nativos de citação do OJS 2. As composições finais e os arquivos suplementares não recebem ARK independentes.

## Instalação

Baixe e descompacte `simpleark-ojs-2-v0.1.0.0.zip` na [Release correspondente](https://github.com/realidadehistoria/simpleark/releases/tag/ojs-2-v0.1.0.0). Instale os dois módulos `.tar.gz` separadamente pelo gerenciador de plugins do OJS:

| Módulo | Caminho |
|---|---|
| Simple ARK (PubID) | `plugins/pubIds/simplearkpubid/` |
| Simple ARK (PubID roteador) | `plugins/generic/simplearkroutebridge/` |

O [roteador](../simplearkroutebridge/README.pt-BR.md) é uma extensão necessária do PubID, carregada automaticamente, sem ativação ou configuração independente. Habilite apenas o PubID em cada revista que o utilizar e configure o prefixo ARK e a NMA. Não são necessárias alterações no núcleo do OJS nem novas tabelas no banco de dados.

Requisitos: MySQL/MariaDB, PDO e `pdo_mysql`, OpenSSL e diretório `files_dir` privado e com permissão de escrita. A API de saída requer cURL, TLS 1.2 e verificação de certificados.

## Recuperação do registro de instalação

Se os arquivos existirem, mas os registros dos plugins estiverem ausentes na tabela `versions`, as rotas públicas poderão falhar.

O arquivo [simpleark-ojs2-registro-versiones.sql](https://github.com/realidadehistoria/simpleark/blob/ojs-2-v0.1.0.0/simpleark-ojs2-registro-versiones.sql) está incluído no ZIP da distribuição. Utilize-o somente no OJS 2.4.8-5, quando os dois módulos 0.1.0.0 já estiverem instalados em seus diretórios e seus registros estiverem ausentes em `versions`. Não o execute se algum diretório estiver ausente, se houver outra versão instalada ou se os registros já existirem.

1. Faça uma cópia de segurança do banco de dados do OJS.
2. No phpMyAdmin, selecione o banco de dados dessa instalação do OJS.
3. Em **Importar**, selecione o arquivo SQL e execute-o.
4. Confira os registros retornados pela consulta final e teste novamente a rota de resolução ARK.

O script insere apenas os registros ausentes dos dois plugins; não atualiza nem exclui registros existentes, ARK ou configurações. Se o problema persistir, revise a instalação antes de fazer outras alterações.

## Compatibilidade retroativa

OJS 2 e PHP 5.6 chegaram ao fim de seus ciclos de manutenção. Recomenda-se realizar testes em uma instalação com cópia de segurança e atualizar quando houver condições para isso. A exportação TSV permite preservar os vínculos durante a migração.

## Autoria e licença

Copyright © 2026 Ismael Cáceres-Correa. Autor e titular dos direitos do código próprio.

Licença do código próprio: [GNU GPL versão 2 exclusivamente (GPL-2.0-only)](LICENSE). Os componentes de terceiros mantêm suas condições originais; consulte [LICENSING.md](LICENSING.md) e [ATTRIBUTION.md](ATTRIBUTION.md).

## Referências

- [ARK Alliance](https://arks.org/)
- [N2T](https://n2t.net/)
- [ARK-CAICYT](https://id.caicyt.gov.ar/index.php)
- [Public Knowledge Project](https://pkp.sfu.ca/)
- [Repositório Simple ARK](https://github.com/realidadehistoria/simpleark)
