---
name: prepare-release
description: Prepara release do payment-pix-for-woocommerce: atualiza versão em README.txt, README.md, CHANGELOG.md, cabeçalho PHP, constante VERSION e workflows .yml baseado no git log
---

# prepare-release (payment-pix-for-woocommerce)

Atualiza **todos** os arquivos que contêm o número de versão para uma nova release do plugin "Pix for WooCommerce" (`payment-pix-for-woocommerce`).

## Parâmetros (via `arguments`)

O usuário pode passar os valores diretamente: `"version=1.14.0 tested_up=7.0 php=8.2 highlights=..."`. Se algum valor faltar, pergunte.

- **version** — nova versão (Stable tag)
- **tested_up** — versão do WP testada (Tested up to)
- **php** — versão mínima do PHP (Requires PHP)
- **highlights** — resumo da versão (opcional, usa git log se vazio)

## Fluxo de execução

### 1. Coletar valores

Se não recebidos via arguments, pergunte um por um. Detecte a versão atual:

```
grep -E "^Stable tag:" README.txt
grep -E "define\('PAYMENT_PIX_FOR_WOOCOMMERCE_VERSION'" payment-pix-for-woocommerce-file.php
```

Data de hoje: use `date +%Y-%m-%d` (ou API de tempo se o shell não estiver disponível).

### 2. Capturar git log

```bash
LAST_TAG=$(git describe --tags --abbrev=0 2>/dev/null)
if [ -z "$LAST_TAG" ]; then
    git log -n 10 --oneline
else
    git log ${LAST_TAG}..HEAD --oneline
fi
```

### 3. Atualizar TODOS os arquivos com versão

A versão aparece em **7 locais** distribuídos em **6 arquivos** (o `README.txt` tem 2 locais: cabeçalho + changelog).

#### 3a. `README.txt`

- `Stable tag:` → nova versão (linha ~6)
- `Tested up to:`, `Requires at least:` e `Requires PHP:` se alterados (linhas ~4-7)
- Adicionar entrada no `== Changelog ==` (topo da seção, **sempre em inglês**), usando o formato `# VERSION - YYYY/MM/DD`. Deixar **uma linha em branco** entre a nova entrada e a anterior:
  ```
  # VERSION - YYYY/MM/DD
  * Item baseado nos commits

  # VERSAO_ANTERIOR - YYYY/MM/DD
  ```
- ⚠️ O `README.txt` também tem a seção `== Upgrade Notice ==`. Adicionar a MESMA entrada no formato `= VERSION =` + bullets no topo dessa seção (a seção está defasada — só é preciso adicionar a nova).

#### 3b. `CHANGELOG.md`

- Adicionar entrada no topo do arquivo, **em português**, no formato `# VERSION - DD/MM/YYYY`:
  ```
  # VERSION - DD/MM/YYYY
  * Item baseado nos commits
  ```
- ⚠️ As entradas deste arquivo são separadas por uma linha contendo **apenas dois espaços** (`  `). Mantenha esse padrão (o `generate-release-body.sh` já faz o trim das linhas em branco).

#### 3c. `payment-pix-for-woocommerce.php` (raiz)

- `* Version:           X` (cabeçalho do plugin, linha ~19)
- `Requires PHP:` se alterado (linha ~20)

#### 3d. `payment-pix-for-woocommerce-file.php`

- `define('PAYMENT_PIX_FOR_WOOCOMMERCE_VERSION', 'X')` (linha ~19)

#### 3e. `README.md`

- `**Testado até:** Y` (linha ~11)
- `**Versão estável:** X` (linha ~12)

#### 3f. `.github/workflows/main.yml`

- `DEPLOY_TAG: "X"` (linha ~11)

#### 3g. `.github/workflows/wordpressRelease.yml`

- `DEPLOY_TAG: "X"` (linha ~9)

## NÃO alterar (pegadinhas do payment-pix-for-woocommerce)

- `package.json` → `"version": "1.1.2"` é do dev container, **não** é a versão do plugin.
- `Includes/LknPaymentPixForWoocommerce.php` → `get_version()` retorna a constante (`PAYMENT_PIX_FOR_WOOCOMMERCE_VERSION`), sem literal — não editar.
- `languages/*.pot` / `.po` / `.mo` → não guardam a versão do plugin.
- Não há constante de migração de DB neste plugin (diferente do woo-rede).

## 4. Validação final

Grep com a versão **antiga**:

```
grep -rn "VERSAO_ANTIGA" --include="*.php" --include="*.md" --include="*.txt" --include="*.yml" . --exclude-dir=node_modules --exclude-dir=vendor
```

Esperado: `CHANGELOG.md` e `README.txt` ainda contêm a versão antiga **apenas** nas entradas antigas do changelog. Qualquer outro arquivo retornando a versão antiga é **erro**.

Grep com a versão **nova**:

```
grep -rn "NOVA_VERSAO" --include="*.php" --include="*.md" --include="*.txt" --include="*.yml" . --exclude-dir=node_modules --exclude-dir=vendor
```

Deve retornar no mínimo: `README.txt` (2x: stable tag + changelog; 3x se incluir Upgrade Notice), `CHANGELOG.md` (1x), `README.md` (1x), `.php` raiz (1x), constante em `-file.php` (1x), `main.yml` (1x), `wordpressRelease.yml` (1x) = **8 matches** no mínimo.
