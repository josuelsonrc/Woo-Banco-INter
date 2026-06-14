=== WooCommerce Pix Banco Inter Empresas ===
Contributors: codex
Tags: woocommerce, pix, banco inter, inter empresas, payment gateway
Requires at least: 6.9
Tested up to: 6.9
Requires PHP: 7.4
Stable tag: 1.0.1
License: GPLv3 or later

Gateway Pix Cobrança do Banco Inter Empresas para WooCommerce.

== Description ==

Adiciona Pix Banco Inter Empresas ao checkout WooCommerce:

* Criação de cobrança imediata Pix via API `/pix/v2/cob/{txid}`.
* QR Code gerado localmente e Pix Copia e Cola.
* Webhook cadastrado automaticamente no Inter.
* Confirmação do pagamento validada diretamente na API antes de concluir o pedido.
* Consulta automática de cobranças pendentes via Action Scheduler ou WP-Cron.
* Compatibilidade com HPOS e checkout em blocos do WooCommerce.
* Compatibilidade com o tema Woodmart, child themes Woodmart e layouts Elementor.

== Compatibility ==

O gateway usa a API padrão de pagamentos do WooCommerce e não exige Woodmart ou Elementor para funcionar.

* Woodmart: o painel Pix é isolado dos estilos globais do tema e funciona com o tema principal ou child theme.
* Elementor: compatível com páginas WooCommerce montadas pelo Elementor e com widgets WooCommerce do Elementor Pro.
* WooCommerce Blocks: disponível no checkout em blocos.

== Installation ==

1. Ative o plugin.
2. No portal Inter Empresas, crie uma aplicação com os escopos `cob.read`, `cob.write` e `webhook.write`.
3. Baixe o certificado e a chave privada da aplicação.
4. Armazene os arquivos do certificado fora da pasta pública do site.
5. Acesse WooCommerce > Configurações > Pagamentos > Pix Banco Inter Empresas.
6. Informe as credenciais, a chave Pix e os caminhos absolutos do certificado e da chave privada.
7. Salve para cadastrar o webhook automaticamente.
8. Faça um pedido de homologação no ambiente Sandbox antes de selecionar Produção.

O webhook precisa estar disponível publicamente em HTTPS. A URL exata aparece nas configurações do gateway.

== Optional wp-config.php constants ==

As credenciais também podem ficar no `wp-config.php`, fora do banco de dados:

`WCIP_INTER_CLIENT_ID`
`WCIP_INTER_CLIENT_SECRET`
`WCIP_INTER_PIX_KEY`
`WCIP_INTER_ACCOUNT`
`WCIP_INTER_CERTIFICATE_PATH`
`WCIP_INTER_PRIVATE_KEY_PATH`
`WCIP_INTER_PRIVATE_KEY_PASSWORD`

== Changelog ==

= 1.0.1 =
* Adiciona compatibilidade visual explícita com Woodmart, child themes Woodmart e layouts Elementor.

= 1.0.0 =
* Primeira versão.

== Third-party libraries ==

QRious 4.0.2 is distributed under the GPLv3 license. See `assets/vendor/Qrious-LICENSE.txt`.
