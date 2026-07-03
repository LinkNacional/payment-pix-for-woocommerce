# language: pt-BR
# encoding: utf-8

@checkout @pix-key @qrcode
Funcionalidade: Geração e exibição do QR Code Pix no Checkout

  Como um cliente da loja WooCommerce
  Quero selecionar o método de pagamento "Pix QR Code" no checkout
  E visualizar o QR Code com o código Pix copiável
  Para que eu possa efetuar o pagamento pelo aplicativo do meu banco

  # ── Regras de negócio (AGENTS.md) ──────────────────────────────
  #
  # - Gateway ID: `lkn_pix_for_woocommerce` (Pix Key — chave direta)
  # - O QR Code e o código "Copia e Cola" são gerados no frontend
  #   via JavaScript a partir dos dados fornecidos por
  #   `wp_localize_script('lkn-woo-payment-pix-js', 'phpVariables', ...)`.
  # - Dados injetados:
  #     pixAmount  → total do pedido (number_format, 2 casas decimais)
  #     pixKeyType → tipo da chave (tel|cpf|cnpj|email|randomKey)
  #     pixKey     → chave Pix cadastrada
  #     pixName    → nome do beneficiário
  #     pixCity    → cidade do beneficiário
  # - Este gateway NÃO possui confirmação automática — o cliente
  #   precisa enviar o comprovante manualmente.
  # - Se a opção "Esconder Pix após pagamento" estiver ativa E o
  #   status do pedido for `processing` ou `completed`, o QR Code
  #   NÃO é exibido.
  #
  # ── Convenções ─────────────────────────────────────────────────
  # @todo — pendente de implementação / correção
  # "QA" no comentário — ponto que merece atenção do QA
  # Campos de formulário referenciados por `data-testid` (padrão
  # para seletores de teste no frontend).

  Contexto:
    Dado que a loja possui o plugin "Pix for WooCommerce" ativo
    E o gateway "Pix QR Code" está habilitado nas configurações
    E o administrador configurou:
      | campo          | valor                        |
      | pix_key_type   | email                        |
      | pix_key        | loja@exemplo.com             |
      | pix_name       | Minha Loja Ltda              |
      | pix_city       | São Paulo                    |
      | hidde_paid_pix | no                           |

  # ── Cenários ───────────────────────────────────────────────────

  @happy-path @smoke
  Cenário: Cliente finaliza pedido e vê o QR Code
    Dado que estou na página de checkout
    E meu carrinho contém 1 produto "Camiseta" de R$ 59,90
    Quando eu seleciono o método de pagamento "Pix QR Code"
    E finalizo o pedido
    Então devo ser redirecionado para a página de "Pedido Recebido"
    E devo ver o título "Instruções de Pagamento (PIX):"
    E devo ver a lista de 8 passos para efetuar o pagamento
    E devo ver o valor "R$ 59,90" exibido na seção do QR Code
    E devo ver um campo de texto somente-leitura contendo o código "Copia e Cola"
    E devo ver um botão "COPIAR" ao lado do campo de texto
    E devo ver uma imagem de QR Code gerada dinamicamente
    # QA: verificar se o QR Code decodifica para o payload Pix BR Code (formato BCB)

  @copy-paste
  Cenário: Cliente copia o código Pix pelo botão COPIAR
    Dado que estou na página de "Pedido Recebido" com o QR Code visível
    Quando eu clico no botão "COPIAR"
    Então o texto do botão deve mudar para "Copiado!"
    E o código Pix deve ser copiado para a área de transferência
    E após 2 segundos o texto do botão deve voltar para "COPIAR"

  @manual-confirmation
  Cenário: Aviso de confirmação manual está visível
    Dado que estou na página de "Pedido Recebido" com o QR Code visível
    Então devo ver o aviso:
      """
      Importante: Este método de pagamento não possui confirmação automática.
      Você deve entrar em contato com a loja e enviar o comprovante de pagamento
      para que seu pedido seja processado.
      """

  @hide-after-payment
  Cenário: QR Code não é exibido para pedido já pago
    Dado que a opção "Esconder Pix após pagamento" está ativa (hidde_paid_pix = yes)
    E o pedido #123 está com status "processing"
    Quando eu visito a página do pedido #123
    Então o QR Code NÃO deve ser exibido
    E a seção de instruções de pagamento NÃO deve ser exibida

  @no-key-configured @todo
  Cenário: Chave Pix não configurada — mensagem de erro no checkout
    Dado que o administrador NÃO preencheu o campo "pix_key"
    Quando eu seleciono "Pix QR Code" no checkout
    Então devo ver uma mensagem de erro informando que o método está indisponível
    # @todo: implementar validação no frontend/backend quando a chave está vazia

  @responsive
  Cenário: QR Code é responsivo em dispositivos móveis
    Dado que estou acessando a página de "Pedido Recebido" em um dispositivo móvel
    Quando a viewport tem largura máxima de 480px
    Então o QR Code deve ser exibido centralizado
    E o campo "Copia e Cola" deve ocupar 100% da largura do container
    E o botão "COPIAR" deve ter tamanho suficiente para toque (mín. 44px de altura)

  @debug
  Cenário: Log de debug é gerado quando o modo debug está ativo
    Dado que o modo debug está ativo (debug = yes)
    Quando um cliente finaliza um pedido com "Pix QR Code"
    Então os dados do Pix (amount, keyType, key, name, city) devem ser registrados no log
    E a meta `_payment_pix_log_added` deve ser definida como true no pedido
    # QA: verificar o log em WooCommerce > Status > Logs
