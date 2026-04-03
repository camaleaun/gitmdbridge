# Playground minimo para o plugin

## Estrutura

- `plugin/gitmdbridge/gitmdbridge.php`: plugin com OAuth GitHub + selecao de repo/branch/folder + auto-discovery
- `playground/blueprint.min.json`: blueprint para ativar o plugin

## Comando recomendado (CLI)

```bash
npx @wp-playground/cli@latest server \
  --auto-mount=./plugin/gitmdbridge \
  --blueprint=./playground/blueprint.min.json \
  --port=9400
```

Depois abra `http://localhost:9400/wp-admin/edit.php`.

## Configurar OAuth GitHub (one-click)

Adicione no `wp-config.php` (ou equivalente no ambiente WP):

```php
define( 'GITMDBRIDGE_GITHUB_CLIENT_ID', 'seu_client_id' );
define( 'GITMDBRIDGE_GITHUB_CLIENT_SECRET', 'seu_client_secret' );
```

Callback URL no app OAuth do GitHub:

```text
http://127.0.0.1:9400/wp-admin/admin-post.php?action=gitmdbridge_github_oauth_callback
```

Sem essas constantes, o plugin ainda funciona em fallback manual com `owner/repository`.

## Fluxo de teste recomendado

1. Ir em `Posts` e clicar em `Connect Git`.
2. Selecionar `GitHub` e clicar em `Connect GitHub with one click`.
3. Escolher `Repository`, `Branch` e `Folder`.
4. Clicar em `Auto-discover docs + i18n`.
5. Confirmar campos detectados: `Docs path`, `i18n path` e `pt-BR path`.

## Repositorios para validar cenarios

- `withastro/docs` (esperado: docs e pt-BR detectaveis)
- `vercel/next.js` (esperado: docs detectavel; i18n parcial)
- `mdn/content` (esperado: estrutura sem i18n padrao pt-BR)

Quando auto-discovery nao encontrar tudo, preencher manualmente os caminhos e salvar.

## Alternativa via run-blueprint

Se sua versao do CLI suportar `--mount` com `run-blueprint`:

```bash
npx @wp-playground/cli@latest run-blueprint \
  --blueprint=./playground/blueprint.min.json \
  --mount=./plugin/gitmdbridge:/wordpress/wp-content/plugins/gitmdbridge
```

Se `run-blueprint` nao aceitar mount na sua versao, use o comando `server` acima.
