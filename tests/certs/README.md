# Material local de certificados (não versionado)

Esta pasta existe só para guardar pares `.crt`/`.key` usados em testes
manuais de webhook (C6, Bradesco, BB). **Nada de conteúdo sensível entra no
repositório.**

Regras:

- Certificado e chave privada nunca são commitados — o `.gitignore` local
  bloqueia tudo, exceto este README e o próprio `.gitignore`.
- Os testes automatizados não dependem desta pasta: `Test_Certificate_Validation`
  gera os pares PEM em tempo de execução e apaga no `tear_down`.
- Se precisar de um par para teste manual, gere localmente e descarte:

```bash
openssl req -x509 -newkey rsa:2048 -nodes -days 1 \
  -subj "/CN=teste.local" \
  -keyout tests/certs/local.key -out tests/certs/local.crt
```

Antes de abrir PR, confirme que nada sensível ficou pendente:

```bash
git status --short tests/certs
git check-ignore -v tests/certs/local.key
```
