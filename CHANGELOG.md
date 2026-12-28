# 1.14.4 - 28/12/2026
* Segurança: o webhook público de devolução do Banco do Brasil não confia mais só no payload. Uma notificação `devolucao` agora reconsulta a API do BB (`GET /pix/v2/pix/{e2eid}`) antes de alterar o pedido e só aplica `refunded` quando o banco confirma a devolução com o mesmo id, status `DEVOLVIDO` e valor igual ou menor que o total do pedido.
* Segurança: o `txid` devolvido pelo banco precisa bater com o gravado no pedido; se a consulta à API falhar ou não houver e2eid, a notificação é ignorada e o pedido permanece no status atual.
* Testes: nova suíte de feature cobrindo devolução forjada, devolução confirmada pelo banco, valor acima do total, `txid` de outro pedido e pedido não pago.

# 1.14.3 - 24/11/2026
* Correção: o upload de certificados do C6, Bradesco e Banco do Brasil valida o conteúdo do arquivo em vez da extensão. Os bancos enviam o certificado e a chave sem extensão no nome, e a validação anterior recusava esses arquivos com a mensagem "Extensão de arquivo inválida". Agora o certificado é reconhecido por `openssl_x509_read()` e a chave por `openssl_pkey_get_private()`; arquivos que não são PEM válido continuam sendo recusados.
* Correção: salvar as configurações com os certificados preenchidos zerava os demais campos (credenciais, chave Pix, ambiente). O save gravava a opção inteira apenas com o que chegava na requisição. Agora as configurações são mescladas com as já existentes e um envio sem dados é recusado com HTTP 400, em vez de sobrescrever tudo (C6, Bradesco e Banco do Brasil).
* Correção: a página de configurações dava refresh ao clicar em "Salvar alterações", porque o script procurava um formulário com `id="mainform"` que o plugin não gera. O envio passou a ser interceptado e enviado por AJAX (C6, Cielo, Rede, Sicoob, Bradesco, Banco do Brasil, Asaas, Getnet, PagHiper e Pix).
* Segurança: validação de nome, limite de 2 MB e bloqueio de código PHP no conteúdo continuam ativos no upload dos certificados.
* Ajuste: removidos os parâmetros de extensão e MIME que deixaram de ser usados nas funções de validação.
* Testes: nova suíte de testes de feature cobrindo a validação de certificado nos três gateways, com casos de arquivo sem extensão, texto comum, código PHP disfarçado, arquivo vazio e path traversal.

# 1.14.2 - 23/11/2026
* Segurança: rate limit de entrada nas rotas públicas — janela deslizante de 30 requisições por minuto por IP nos webhooks (C6, Bradesco, Banco do Brasil, Sicoob, PagHiper e Getnet) e de 40 por minuto nas rotas de consulta de status, com resposta HTTP 429. Ao exceder, o IP fica bloqueado por 10 minutos e os administradores do site recebem um e-mail de alerta.
* Segurança: o valor informado pela instituição passa a ser comparado com o total do pedido antes da confirmação (C6, Bradesco, Banco do Brasil, Sicoob e Asaas). Divergência para menos mantém o pedido pendente, registra a nota e grava a meta `_<gateway>_amount_mismatch`.
* Correção: `pixCompleteStatus()` do Pix Rede lia a configuração do Cielo (`woocommerce_lkn_cielo_pix_for_woocommerce_settings`) e usava o status de conclusão errado.
* Correção: a rota `clearOrderLogs` validava apenas o `gateway_id` como texto; um valor vazio apagava a meta de log de todos os gateways. Agora há lista de gateways permitidos e resposta 400 para valor inválido.
* Ajuste: `clearOrderLogs` processa os pedidos em lotes de 200 em vez de carregar todos de uma vez, e devolve apenas a contagem de registros limpos.

# 1.14.1 - 23/11/2026
* Correção de segurança: os webhooks do C6, Bradesco, Banco do Brasil, Sicoob e PagHiper não confirmam mais o pagamento com base apenas no conteúdo da requisição.
* Correção de segurança: o status do pagamento passa a ser consultado na API da instituição antes de alterar o pedido, e a confirmação só ocorre com o status de pagamento concluído.
* Correção de segurança: validação do identificador da transação contra o gravado no pedido e rejeição de notificações repetidas.
* Ajuste: registro do IP de origem do webhook nos metadados do pedido, para auditoria.
* Ajuste: quando a consulta à API falha, a notificação é recusada e o pedido permanece pendente.
* Ajuste: catálogo de tradução regenerado — o .pot estava defasado desde a 1.14.0 e faltavam 127 strings (Asaas, Getnet, estornos e devoluções).
* Correção: 19 strings usavam o domínio de texto errado (`payment-pix-for-woocommerce`) e nunca eram traduzidas.
* Ajuste: tradução pt_BR completa (614/614, sem fuzzy e sem obsoletas) e .mo regerado.
* Ajuste: readme.txt renomeado para minúsculas e mantido em inglês no repositório como documentação enxuta, com a linha do tempo do changelog no formato oficial e as datas restauradas.
* Ajuste: o pacote do release leva apenas o .pot; .po e .mo continuam versionados no repositório.

# 1.14.0 - 18/09/2026
* Novo: Gateway de pagamento Pix Asaas.
* Novo: Gateway de pagamento Pix Getnet.
* Ajuste: Estilo dos gateways de pagamento para maior compatibilidade com temas.
* Correção: Botão de geração de Pix do C6 no checkout.
  
# 1.13.0 - 04/08/2026
* Novo: Auto-refresh ao detectar a conclusão do pedido PIX C6 no front-end.
  
# 1.12.0 - 31/07/2026
* Novo: Gateway de pagamento do Banco do Brasil.
* Ajuste: Textos pendentes de tradução. 
  
# 1.11.4 - 20/07/2026
* Ajuste: Rótulo de callback do C6.
  
# 1.11.3 - 20/07/2026
* Ajuste: Carregamento do construtor do gateway de pagamento Bradesco.
* Ajuste: Parâmetro de requisição do Bradesco + C6.

# 1.11.2 - 06/07/2026
* Ajuste: Imagem do gateway de pagamento na versão do checkout por shortcode.

# 1.11.1 - 03/07/2026
* Ajuste: Detecção do componente de CPF/CNPJ.

# 1.11.0 - 23/06/2026
* Novo template padronizado para os gateways de pagamento PIX.
* Ajustes nos gateways de pagamento para detecção do campo de CPF/CNPJ.

# 1.10.3 - 14/05/2026
* Novo ícone e banner para o plugin.

# 1.10.2 - 08/05/2026
* Ajuste no id do campo do Bradesco.
* Ajuste no layout da Cielo.

# 1.10.1 - 08/05/2026
* Ajuste no script na página do checkout clássico.

# 1.10.0 - 05/05/2026
* Novo gateway de pagamento Bradesco PIX.

# 1.9.0 - 04/05/2026
* Novo gateway de pagamento SICOOB PIX.

# 1.8.0 - 26/03/2026
* Ajustes no gateway de pagamento da C6.

# 1.7.0 - 23/03/2026
* Novo sistema de webhook para C6.
* Ajuste nas notas do pedido no C6.

# 1.6.3 - 19/03/2026
* Remoção da validação MIME para os arquivos de certificado.

# 1.6.2 - 16/03/2026
* Ajuste na validação dos arquivos CRT + KEY.

# 1.6.1 - 12/03/2026
* Ajuste nas mensagens de erro ao salvar os dados na página de configuração do gateway.

# 1.6.0 - 11/03/2026
* Ajuste no sistema de upload de certificado do C6.
* Ajuste nas templates do C6, Rede, Cielo e PagHiper.
* Ajuste de segurança nas rotas de requisição.

# 1.5.0 - 09/03/2026
* Novo sistema cron para o pagamento PIX C6.

# 1.4.0 - 24/12/2025
* Novo gateway de pagamento Cielo PIX.
* Novo gateway de pagamento Rede PIX.

# 1.3.0 - 17/11/2025
* Nova template PIX para o PIX básico.
* Nova template PIX para o PagHiper.

# 1.2.2 - 29/10/2025
* Correção nos métodos de pagamento PIX básico + PagHiper.

# 1.2.1 - 25/09/2025
* Ajustes para o ambiente Wordpress.
* Correção nas traduções.
* Ajuste no README.md

# 1.2.0 - 22/09/2025
* Novo gateway de pagamento C6 PIX.
* Novo template C6 PIX.

# 1.1.3 - 23/04/2025
* Alteração em actions para fazer atualizações automáticas.

# 1.1.2 - 25/02/2025
* Mudança no template padrão do método de pagamento PIX.

# 1.1.1 - 04/11/2024
* Inclusão do arquivo composer.json no main.yml.
* Correção na inserção dos scripts.
* Correção na documentação do PagHiper.
* Ajuste do nome da variável de tradução.
* Adição de verificações nas variáveis $_POST e $_GET.
* Verificação de escapes para atributos e URLs no conteúdo dos templates.

# 1.1.0 - 04/09/2024
* Adição de modal para compartilhar o código do Pix;
* Adição de QRCode do Pix nas configuração do administrador;
* Adição de configuração para ocultar código do Pix quando o pedido for pago.

# 1.0.0 - 19/08/2024
* Lançamento do plugin.
