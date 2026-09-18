---
name: open-pr
description: Abre PR de dev → main no payment-pix-for-woocommerce no padrão Link Nacional (título VERSION - repo(resumo); corpo com metadados e CHANGELOG)
---

# open-pr (payment-pix-for-woocommerce)

Abre um Pull Request de `dev` → `main` via `gh pr create`, no padrão Link Nacional, para o repositório `payment-pix-for-woocommerce`.

## Parâmetros (via `arguments`)

O usuário pode passar: `version=1.13.0 tested_up=7.0 summary=Novo gateway BB + auto-refresh`. Qualquer valor ausente é extraído do código.

- **version** — versão da release (Stable tag / cabeçalho PHP)
- **tested_up** — WP testado até
- **summary** — resumo CURTO usado no TÍTULO. Se ausente, derive da entrada mais recente do `CHANGELOG.md` (NÃO do `git log`).

## Fluxo de execução

### 1. Extrair metadados (se não vierem nos arguments)

```bash
# Cabeçalho PHP (fonte da verdade da versão)
grep -m1 -E "^\s*\*\s*Version:" payment-pix-for-woocommerce.php
grep -m1 -E "^\s*\*\s*Requires PHP:" payment-pix-for-woocommerce.php

# README.txt (Tested up to / Stable tag)
grep -m1 -i "^Tested up to:" README.txt
grep -m1 -i "^Stable tag:" README.txt

# Nome do repositório no GitHub (NÃO usar basename $PWD)
REPO_NAME=$(basename -s .git "$(git config --get remote.origin.url)")
# → payment-pix-for-woocommerce
```

### 2. Ler o changelog da versão atual (fonte do resumo e dos bullets)

⚠️ **Regra anti-redundância.** NÃO use `git log` para gerar o resumo — o range de commits está dessincronizado e traz itens de versões já publicadas. Leia a entrada mais recente do changelog:

```bash
# Preferir CHANGELOG.md (português). Fallback: README.txt, seção == Changelog ==.
head -n 20 CHANGELOG.md
```

A entrada mais recente tem o formato `# VERSION - DD/MM/AA` seguido de bullets `* ...`.

- **TÍTULO**: resuma esses bullets em uma frase curta (≤ ~12 palavras).
- **CORPO (seção CHANGELOG)**: copie os bullets das `CHANGELOG.md` (português), sem hash e sem reescrever.

> Dica: o corpo do PR é o **mesmo** conteúdo do release body gerado pelo workflow. Para reproduzi-lo localmente:
> `bash .github/scripts/generate-release-body.sh`

### 3. Montar TÍTULO

Formato exato (obrigatório) — **sem espaço antes do parêntese**:

```
VERSION - REPO_NAME(RESUMO_CURTO)
```

Exemplo:

```
1.13.0 - payment-pix-for-woocommerce(Novo gateway de pagamento (BB) + ajuste na validação do campo de CPF/CNPJ + auto-refresh)
```

### 4. Montar CORPO

Use exatamente este gabarito. Os campos de cabeçalho saem do `README.txt`/cabeçalho PHP; a Descrição e a Instalação são boilerplate fixo; só o CHANGELOG e a versão variam:

```markdown
# Pix Payment Gateway for WooCommerce
Contribuidores: linknacional
Link: https://www.linknacional.com.br/wordpress/
Tags: woocommerce, pagamento, pix, c6, sicoob, bradesco, paghiper, Cielo
Testado até: {TESTED_UP}
Versão estável: {VERSION}
Licença: GPLv2 ou posterior
URI da Licença: https://opensource.org/licenses/MIT
Traduções: Português(Brasil) / Inglês

Receba pagamentos por meio do Pix, Pix com PagHiper, Pix Cielo, Pix C6, Pix SICOOB ou Pix Bradesco diretamente na sua loja WooCommerce.

## Descrição

Integre Pix, Pix com PagHiper, Pix Cielo, Pix C6, Pix SICOOB ou Pix Bradesco à sua loja WooCommerce e habilite seus clientes a pagarem via Pix.

A [PagHiper](https://www.paghiper.com) é uma plataforma de pagamentos que oferece gateway seguro e eficiente para empresas aceitarem Pix no Brasil. Ao escolher Pix como método de pagamento, os dados da transação são enviados com segurança para a PagHiper processar o pagamento.

O Pix C6 é uma nova opção de gateway de pagamento Pix, permitindo integração direta com o banco C6 para geração de cobranças Pix.

O Pix SICOOB é uma nova opção de gateway de pagamento Pix, permitindo integração direta com o banco SICOOB para geração de cobranças Pix.

O Pix Bradesco é uma nova opção de gateway de pagamento Pix, permitindo integração direta com o banco Bradesco para geração de cobranças Pix com certificados mTLS.

O Pix Cielo é uma nova opção de gateway de pagamento Pix permitindo o uso direto da API Cielo para geração de cobranças Pix.

**Dependências**

Este plugin depende do WooCommerce. Certifique-se de que o WooCommerce está instalado e configurado antes de instalar o Pix Payment Gateway for WooCommerce.

**Instruções de uso**

1. Procure na barra lateral do WordPress por 'Pix Payment Gateway for WooCommerce'.
2. Nas opções do WooCommerce, acesse 'Pagamentos' e configure 'Pix', 'Pix com PagHiper', 'Pix Cielo', 'Pix C6', 'Pix SICOOB' ou 'Pix Bradesco' como preferido.
3. Configure as credenciais necessárias para o gateway selecionado.
4. Para o Pix Bradesco, faça upload também dos certificados mTLS (.cert e .key).
5. Salve as configurações.

Pronto! Seus clientes poderão pagar via Pix.

## Instalação

1. Baixe o plugin.
2. No painel administrativo do WordPress, vá para Plugins > Adicionar Novo.
3. Clique em "Enviar Plugin" e selecione o arquivo ZIP do plugin que você baixou.
4. Clique em "Instalar Agora" e, em seguida, em "Ativar Plugin".
5. Certifique-se de que o plugin WooCommerce também está ativado.

## CHANGELOG:

{BULLETS copiados da entrada mais recente do CHANGELOG.md, no formato "* Item". NÃO invente a partir do git log.}
```

### 5. Abrir o PR

Sempre `dev` → `main`:

```bash
gh pr create \
  --base main \
  --head dev \
  --title "VERSION - REPO_NAME(RESUMO_CURTO)" \
  --body "$(cat <<'EOF'
...corpo...
EOF
)"
```

### 6. Confirmar

Mostre a URL retornada pelo `gh` e o comando usado. Se o PR já existir para `dev` → `main`, o `gh` vai avisar — não force `--force` sem pedir.

## Regras

- **Nunca** edite arquivos do repo para abrir o PR (é só `gh pr create`).
- Título SEMPRE no formato `VERSION - payment-pix-for-woocommerce(resumo)`, **sem espaço antes do parêntese**.
- `REPO_NAME` é o nome do repositório no GitHub (`payment-pix-for-woocommerce`) — derive via `git config --get remote.origin.url`, não de `basename $PWD`.
- Corpo SEMPRE com o cabeçalho de metadados, Descrição, Instalação e a seção `## CHANGELOG:` com os bullets da versão.
- Se `version` / `tested_up` divergirem entre o cabeçalho PHP e o `README.txt`, use o **cabeçalho PHP** e avise.
- Nunca inclua hashes de commit no corpo.
- Bullets do corpo SEMPRE vindos da entrada mais recente do `CHANGELOG.md` — nunca do `git log`.
