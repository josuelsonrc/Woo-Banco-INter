<?php
/**
 * WooCommerce payment gateway.
 *
 * @package WooCommerce_Inter_Pix
 */

defined( 'ABSPATH' ) || exit;

/**
 * Pix Banco Inter Empresas gateway.
 */
class WC_Gateway_Inter_Pix extends WC_Payment_Gateway {

	/**
	 * Avoids rendering the payment panel twice on the same request.
	 *
	 * @var array<int,bool>
	 */
	private static $rendered_orders = array();

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->id                 = 'inter_pix';
		$this->icon               = '';
		$this->has_fields         = false;
		$this->method_title       = __( 'Pix Banco Inter Empresas', 'woocommerce-inter-pix' );
		$this->method_description = __( 'Receba pagamentos por Pix Cobrança do Banco Inter Empresas.', 'woocommerce-inter-pix' );
		$this->supports           = array( 'products' );

		$this->init_form_fields();
		$this->init_settings();

		$this->title       = $this->get_option( 'title', __( 'Pix', 'woocommerce-inter-pix' ) );
		$this->description = $this->get_option( 'description', __( 'Pague com Pix usando QR Code ou Pix Copia e Cola.', 'woocommerce-inter-pix' ) );
		$this->enabled     = $this->get_option( 'enabled', 'no' );

		add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
		add_action( 'woocommerce_thankyou_' . $this->id, array( $this, 'thankyou_page' ) );
		add_action( 'woocommerce_order_details_after_order_table', array( $this, 'order_details' ) );
		add_action( 'woocommerce_email_after_order_table', array( $this, 'email_instructions' ), 10, 4 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_payment_assets' ) );
	}

	/**
	 * Defines payment gateway settings.
	 *
	 * @return void
	 */
	public function init_form_fields() {
		$this->form_fields = array(
			'enabled'              => array(
				'title'   => __( 'Ativar', 'woocommerce-inter-pix' ),
				'type'    => 'checkbox',
				'label'   => __( 'Ativar Pix Banco Inter Empresas', 'woocommerce-inter-pix' ),
				'default' => 'no',
			),
			'title'                => array(
				'title'       => __( 'Título no checkout', 'woocommerce-inter-pix' ),
				'type'        => 'text',
				'default'     => __( 'Pix', 'woocommerce-inter-pix' ),
				'desc_tip'    => true,
				'description' => __( 'Nome exibido ao cliente durante o pagamento.', 'woocommerce-inter-pix' ),
			),
			'description'          => array(
				'title'       => __( 'Descrição', 'woocommerce-inter-pix' ),
				'type'        => 'textarea',
				'default'     => __( 'Pague com Pix usando QR Code ou Pix Copia e Cola.', 'woocommerce-inter-pix' ),
				'description' => __( 'Texto exibido abaixo da forma de pagamento.', 'woocommerce-inter-pix' ),
			),
			'environment'          => array(
				'title'       => __( 'Ambiente', 'woocommerce-inter-pix' ),
				'type'        => 'select',
				'default'     => 'sandbox',
				'options'     => array(
					'sandbox'    => __( 'Sandbox', 'woocommerce-inter-pix' ),
					'production' => __( 'Produção', 'woocommerce-inter-pix' ),
				),
				'description' => __( 'Use Sandbox durante a homologação e Produção para receber pagamentos reais.', 'woocommerce-inter-pix' ),
			),
			'client_id'            => array(
				'title'       => __( 'Client ID', 'woocommerce-inter-pix' ),
				'type'        => 'text',
				'description' => __( 'Client ID da aplicação criada no portal Inter Empresas.', 'woocommerce-inter-pix' ),
			),
			'client_secret'        => array(
				'title'       => __( 'Client Secret', 'woocommerce-inter-pix' ),
				'type'        => 'password',
				'description' => __( 'Armazenado criptografado. Deixe vazio para manter o valor atual.', 'woocommerce-inter-pix' ),
			),
			'pix_key'              => array(
				'title'       => __( 'Chave Pix recebedora', 'woocommerce-inter-pix' ),
				'type'        => 'text',
				'description' => __( 'Chave Pix vinculada à conta Inter Empresas.', 'woocommerce-inter-pix' ),
			),
			'account'              => array(
				'title'       => __( 'Conta corrente', 'woocommerce-inter-pix' ),
				'type'        => 'text',
				'description' => __( 'Opcional. Enviada no cabeçalho x-conta-corrente quando sua aplicação exigir.', 'woocommerce-inter-pix' ),
			),
			'certificate_path'     => array(
				'title'       => __( 'Caminho do certificado', 'woocommerce-inter-pix' ),
				'type'        => 'text',
				'placeholder' => '/caminho/seguro/inter.crt',
				'description' => __( 'Caminho absoluto no servidor para o certificado CRT ou PEM. Mantenha o arquivo fora da pasta pública do site.', 'woocommerce-inter-pix' ),
			),
			'private_key_path'     => array(
				'title'       => __( 'Caminho da chave privada', 'woocommerce-inter-pix' ),
				'type'        => 'text',
				'placeholder' => '/caminho/seguro/inter.key',
				'description' => __( 'Caminho absoluto no servidor para a chave privada KEY ou PEM. Mantenha o arquivo fora da pasta pública do site.', 'woocommerce-inter-pix' ),
			),
			'private_key_password' => array(
				'title'       => __( 'Senha da chave privada', 'woocommerce-inter-pix' ),
				'type'        => 'password',
				'description' => __( 'Opcional e armazenada criptografada. Deixe vazio para manter o valor atual.', 'woocommerce-inter-pix' ),
			),
			'expiration_minutes'   => array(
				'title'             => __( 'Expiração da cobrança', 'woocommerce-inter-pix' ),
				'type'              => 'number',
				'default'           => '30',
				'description'       => __( 'Tempo em minutos para o cliente concluir o Pix.', 'woocommerce-inter-pix' ),
				'custom_attributes' => array(
					'min'  => '1',
					'max'  => '1440',
					'step' => '1',
				),
			),
			'register_webhook'     => array(
				'title'       => __( 'Webhook', 'woocommerce-inter-pix' ),
				'type'        => 'checkbox',
				'label'       => __( 'Cadastrar webhook automaticamente ao salvar', 'woocommerce-inter-pix' ),
				'default'     => 'yes',
				'description' => sprintf(
					/* translators: %s: webhook URL. */
					__( 'URL pública que será cadastrada no Inter: %s', 'woocommerce-inter-pix' ),
					'<code>' . esc_html( rest_url( 'wcip/v1/webhook/inter' ) ) . '</code>'
				),
			),
			'debug'                => array(
				'title'       => __( 'Logs', 'woocommerce-inter-pix' ),
				'type'        => 'checkbox',
				'label'       => __( 'Registrar eventos técnicos no log do WooCommerce', 'woocommerce-inter-pix' ),
				'default'     => 'no',
				'description' => __( 'Não registra credenciais nem o conteúdo completo das cobranças.', 'woocommerce-inter-pix' ),
			),
		);
	}

	/**
	 * Encrypts a new client secret or preserves the existing one.
	 *
	 * @param string $key Setting key.
	 * @param string $value Submitted value.
	 * @return string
	 */
	public function validate_client_secret_field( $key, $value ) {
		return $this->validate_sensitive_field( $key, $value );
	}

	/**
	 * Encrypts a new private key password or preserves the existing one.
	 *
	 * @param string $key Setting key.
	 * @param string $value Submitted value.
	 * @return string
	 */
	public function validate_private_key_password_field( $key, $value ) {
		return $this->validate_sensitive_field( $key, $value );
	}

	/**
	 * Outputs password settings without exposing encrypted database values.
	 *
	 * @param string              $key Setting key.
	 * @param array<string,mixed> $data Field data.
	 * @return string
	 */
	public function generate_password_html( $key, $data ) {
		$field_key = $this->get_field_key( $key );
		$data      = wp_parse_args(
			$data,
			array(
				'title'             => '',
				'disabled'          => false,
				'class'             => '',
				'css'               => '',
				'placeholder'       => '',
				'type'              => 'text',
				'desc_tip'          => false,
				'description'       => '',
				'custom_attributes' => array(),
			)
		);

		ob_start();
		?>
		<tr valign="top">
			<th scope="row" class="titledesc">
				<label for="<?php echo esc_attr( $field_key ); ?>"><?php echo wp_kses_post( $data['title'] ); ?> <?php echo $this->get_tooltip_html( $data ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></label>
			</th>
			<td class="forminp">
				<fieldset>
					<legend class="screen-reader-text"><span><?php echo wp_kses_post( $data['title'] ); ?></span></legend>
					<input class="input-text regular-input <?php echo esc_attr( $data['class'] ); ?>" type="password" name="<?php echo esc_attr( $field_key ); ?>" id="<?php echo esc_attr( $field_key ); ?>" value="" placeholder="<?php echo esc_attr( $data['placeholder'] ); ?>" autocomplete="new-password" />
					<?php echo $this->get_description_html( $data ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</fieldset>
			</td>
		</tr>
		<?php
		return ob_get_clean();
	}

	/**
	 * Saves settings and optionally registers the webhook.
	 *
	 * @return bool
	 */
	public function process_admin_options() {
		$saved = parent::process_admin_options();
		$this->init_settings();

		if ( 'yes' !== $this->get_option( 'register_webhook', 'yes' ) ) {
			return $saved;
		}

		$client = $this->get_api_client();
		$valid  = $client->validate_configuration();
		if ( is_wp_error( $valid ) ) {
			$this->add_admin_error( $valid->get_error_message() );
			return $saved;
		}

		$result = $client->register_webhook( rest_url( 'wcip/v1/webhook/inter' ) );
		if ( is_wp_error( $result ) ) {
			$this->add_admin_error( $result->get_error_message() );
		} else {
			$this->add_admin_message( __( 'Webhook Pix cadastrado no Banco Inter.', 'woocommerce-inter-pix' ) );
		}

		return $saved;
	}

	/**
	 * Ensures Pix appears only when it can be used.
	 *
	 * @return bool
	 */
	public function is_available() {
		if ( 'BRL' !== get_woocommerce_currency() ) {
			return false;
		}

		if ( is_wp_error( $this->get_api_client()->validate_configuration() ) ) {
			return false;
		}

		return parent::is_available();
	}

	/**
	 * Creates the Pix charge and redirects to the thank-you page.
	 *
	 * @param int $order_id Order ID.
	 * @return array<string,string>|void
	 */
	public function process_payment( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			wc_add_notice( __( 'Pedido inválido.', 'woocommerce-inter-pix' ), 'error' );
			return;
		}

		$response = $this->get_api_client()->create_charge( $order );
		if ( is_wp_error( $response ) ) {
			wc_add_notice( $response->get_error_message(), 'error' );
			return;
		}

		if ( empty( $response['txid'] ) || empty( $response['pixCopiaECola'] ) ) {
			wc_add_notice( __( 'O Banco Inter não retornou os dados completos do Pix. Tente novamente.', 'woocommerce-inter-pix' ), 'error' );
			return;
		}

		$expiration = time() + max( 60, absint( $this->get_option( 'expiration_minutes', 30 ) ) * MINUTE_IN_SECONDS );
		$order->update_meta_data( '_wcip_txid', sanitize_text_field( $response['txid'] ) );
		$order->update_meta_data( '_wcip_pix_copy_paste', sanitize_textarea_field( $response['pixCopiaECola'] ) );
		$order->update_meta_data( '_wcip_inter_status', isset( $response['status'] ) ? sanitize_text_field( $response['status'] ) : 'ATIVA' );
		$order->update_meta_data( '_wcip_expiration_at', $expiration );
		$order->update_status( 'on-hold', __( 'Aguardando pagamento Pix pelo Banco Inter.', 'woocommerce-inter-pix' ) );
		$order->save();

		wc_reduce_stock_levels( $order_id );
		WCIP_Webhook_Handler::schedule_status_check( $order_id );

		if ( function_exists( 'WC' ) && WC()->cart ) {
			WC()->cart->empty_cart();
		}

		return array(
			'result'   => 'success',
			'redirect' => $this->get_return_url( $order ),
		);
	}

	/**
	 * Loads payment panel assets before the page header is rendered.
	 *
	 * @return void
	 */
	public function enqueue_payment_assets() {
		if ( ! is_order_received_page() && ! is_view_order_page() ) {
			return;
		}

		wp_enqueue_style( 'wcip-checkout', WCIP_URL . 'assets/css/checkout.css', array(), WCIP_VERSION );
		wp_enqueue_script( 'wcip-qrious', WCIP_URL . 'assets/vendor/qrious.min.js', array(), '4.0.2', true );
		wp_enqueue_script( 'wcip-checkout', WCIP_URL . 'assets/js/checkout.js', array( 'wcip-qrious' ), WCIP_VERSION, true );
	}

	/**
	 * Displays Pix instructions after checkout.
	 *
	 * @param int $order_id Order ID.
	 * @return void
	 */
	public function thankyou_page( $order_id ) {
		$this->render_payment_panel( wc_get_order( $order_id ) );
	}

	/**
	 * Displays Pix instructions inside My Account order details.
	 *
	 * @param WC_Order $order Order.
	 * @return void
	 */
	public function order_details( $order ) {
		$this->render_payment_panel( $order );
	}

	/**
	 * Adds the Pix copy-paste string to customer emails while pending.
	 *
	 * @param WC_Order $order Order.
	 * @param bool     $sent_to_admin Whether this is an admin email.
	 * @param bool     $plain_text Whether this is plain text.
	 * @param WC_Email $email Email object.
	 * @return void
	 */
	public function email_instructions( $order, $sent_to_admin, $plain_text, $email ) {
		unset( $email );
		if ( $sent_to_admin || ! $this->is_waiting_for_pix( $order ) ) {
			return;
		}

		$code = (string) $order->get_meta( '_wcip_pix_copy_paste' );
		if ( '' === $code ) {
			return;
		}

		if ( $plain_text ) {
			echo "\n" . esc_html__( 'Pix Copia e Cola:', 'woocommerce-inter-pix' ) . "\n" . esc_html( $code ) . "\n";
			return;
		}

		echo '<h2>' . esc_html__( 'Pague com Pix', 'woocommerce-inter-pix' ) . '</h2>';
		echo '<p>' . esc_html__( 'Use o Pix Copia e Cola abaixo para concluir o pagamento:', 'woocommerce-inter-pix' ) . '</p>';
		echo '<p style="word-break:break-all"><code>' . esc_html( $code ) . '</code></p>';
	}

	/**
	 * Returns runtime settings, honoring optional wp-config.php constants.
	 *
	 * @return array<string,string>
	 */
	public function get_runtime_settings() {
		return array(
			'environment'          => $this->get_option( 'environment', 'sandbox' ),
			'client_id'            => defined( 'WCIP_INTER_CLIENT_ID' ) ? WCIP_INTER_CLIENT_ID : $this->get_option( 'client_id', '' ),
			'client_secret'        => defined( 'WCIP_INTER_CLIENT_SECRET' ) ? WCIP_INTER_CLIENT_SECRET : wcip_decrypt_secret( $this->get_option( 'client_secret', '' ) ),
			'pix_key'              => defined( 'WCIP_INTER_PIX_KEY' ) ? WCIP_INTER_PIX_KEY : $this->get_option( 'pix_key', '' ),
			'account'              => defined( 'WCIP_INTER_ACCOUNT' ) ? WCIP_INTER_ACCOUNT : $this->get_option( 'account', '' ),
			'certificate_path'     => defined( 'WCIP_INTER_CERTIFICATE_PATH' ) ? WCIP_INTER_CERTIFICATE_PATH : $this->get_option( 'certificate_path', '' ),
			'private_key_path'     => defined( 'WCIP_INTER_PRIVATE_KEY_PATH' ) ? WCIP_INTER_PRIVATE_KEY_PATH : $this->get_option( 'private_key_path', '' ),
			'private_key_password' => defined( 'WCIP_INTER_PRIVATE_KEY_PASSWORD' ) ? WCIP_INTER_PRIVATE_KEY_PASSWORD : wcip_decrypt_secret( $this->get_option( 'private_key_password', '' ) ),
			'expiration_minutes'   => $this->get_option( 'expiration_minutes', '30' ),
			'debug'                => $this->get_option( 'debug', 'no' ),
		);
	}

	/**
	 * Returns an API client using current settings.
	 *
	 * @return WCIP_API_Client
	 */
	public function get_api_client() {
		return new WCIP_API_Client( $this->get_runtime_settings() );
	}

	/**
	 * Saves encrypted secret fields.
	 *
	 * @param string $key Setting key.
	 * @param string $value Submitted value.
	 * @return string
	 */
	private function validate_sensitive_field( $key, $value ) {
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return isset( $this->settings[ $key ] ) ? $this->settings[ $key ] : '';
		}

		return wcip_encrypt_secret( $value );
	}

	/**
	 * Outputs the QR Code and copy-paste panel for an unpaid order.
	 *
	 * @param WC_Order|false $order Order.
	 * @return void
	 */
	private function render_payment_panel( $order ) {
		if ( ! $this->is_waiting_for_pix( $order ) || isset( self::$rendered_orders[ $order->get_id() ] ) ) {
			return;
		}

		$code = (string) $order->get_meta( '_wcip_pix_copy_paste' );
		if ( '' === $code ) {
			return;
		}

		self::$rendered_orders[ $order->get_id() ] = true;
		$this->enqueue_payment_assets();

		$status_url = add_query_arg(
			'key',
			$order->get_order_key(),
			rest_url( 'wcip/v1/orders/' . $order->get_id() . '/status' )
		);
		?>
		<section class="wcip-pix-box" data-pix-code="<?php echo esc_attr( $code ); ?>" data-status-url="<?php echo esc_url( $status_url ); ?>">
			<div class="wcip-pix-box__heading">
				<h2><?php esc_html_e( 'Pague com Pix', 'woocommerce-inter-pix' ); ?></h2>
				<span class="wcip-pix-box__badge"><?php esc_html_e( 'Banco Inter', 'woocommerce-inter-pix' ); ?></span>
			</div>
			<div class="wcip-pix-box__content">
				<div class="wcip-pix-box__qr">
					<canvas class="wcip-pix-box__canvas" width="220" height="220" aria-label="<?php esc_attr_e( 'QR Code Pix', 'woocommerce-inter-pix' ); ?>"></canvas>
				</div>
				<div class="wcip-pix-box__details">
					<p><?php esc_html_e( 'Escaneie o QR Code no aplicativo do seu banco ou use o Pix Copia e Cola.', 'woocommerce-inter-pix' ); ?></p>
					<label for="wcip-pix-code-<?php echo esc_attr( $order->get_id() ); ?>"><?php esc_html_e( 'Pix Copia e Cola', 'woocommerce-inter-pix' ); ?></label>
					<textarea id="wcip-pix-code-<?php echo esc_attr( $order->get_id() ); ?>" class="wcip-pix-box__code" rows="4" readonly><?php echo esc_textarea( $code ); ?></textarea>
					<button type="button" class="button wcip-pix-box__copy"><?php esc_html_e( 'Copiar código Pix', 'woocommerce-inter-pix' ); ?></button>
					<p class="wcip-pix-box__status" role="status"><?php esc_html_e( 'Aguardando confirmação do pagamento.', 'woocommerce-inter-pix' ); ?></p>
				</div>
			</div>
		</section>
		<?php
	}

	/**
	 * Checks whether an order is still waiting for its Pix confirmation.
	 *
	 * @param WC_Order|false $order Order.
	 * @return bool
	 */
	private function is_waiting_for_pix( $order ) {
		return $order
			&& 'inter_pix' === $order->get_payment_method()
			&& ! $order->is_paid()
			&& $order->has_status( array( 'pending', 'on-hold', 'failed' ) );
	}

	/**
	 * Adds an admin settings error when WooCommerce helpers are available.
	 *
	 * @param string $message Message.
	 * @return void
	 */
	private function add_admin_error( $message ) {
		if ( class_exists( 'WC_Admin_Settings' ) ) {
			WC_Admin_Settings::add_error( $message );
		}
	}

	/**
	 * Adds an admin success message when WooCommerce helpers are available.
	 *
	 * @param string $message Message.
	 * @return void
	 */
	private function add_admin_message( $message ) {
		if ( class_exists( 'WC_Admin_Settings' ) ) {
			WC_Admin_Settings::add_message( $message );
		}
	}
}
