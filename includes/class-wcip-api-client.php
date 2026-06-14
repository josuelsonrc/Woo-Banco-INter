<?php
/**
 * Banco Inter Empresas Pix API client.
 *
 * @package WooCommerce_Inter_Pix
 */

defined( 'ABSPATH' ) || exit;

/**
 * Handles OAuth and mTLS requests to the Inter Pix API.
 */
class WCIP_API_Client {

	/**
	 * Gateway settings.
	 *
	 * @var array<string,string>
	 */
	private $settings;

	/**
	 * WooCommerce logger.
	 *
	 * @var WC_Logger|null
	 */
	private $logger;

	/**
	 * Constructor.
	 *
	 * @param array<string,string> $settings Runtime settings.
	 */
	public function __construct( $settings ) {
		$this->settings = $settings;
		$this->logger   = function_exists( 'wc_get_logger' ) ? wc_get_logger() : null;
	}

	/**
	 * Checks whether the required credentials can be used.
	 *
	 * @return true|WP_Error
	 */
	public function validate_configuration() {
		if ( ! function_exists( 'curl_init' ) ) {
			return new WP_Error( 'wcip_missing_curl', __( 'A extensão cURL do PHP é obrigatória para conectar ao Banco Inter.', 'woocommerce-inter-pix' ) );
		}

		foreach ( array( 'client_id', 'client_secret', 'pix_key', 'certificate_path', 'private_key_path' ) as $key ) {
			if ( empty( $this->settings[ $key ] ) ) {
				return new WP_Error( 'wcip_missing_setting', __( 'Complete as credenciais e os caminhos do certificado Pix do Banco Inter.', 'woocommerce-inter-pix' ) );
			}
		}

		if ( ! is_readable( $this->settings['certificate_path'] ) || ! is_readable( $this->settings['private_key_path'] ) ) {
			return new WP_Error( 'wcip_unreadable_certificate', __( 'O certificado ou a chave privada do Banco Inter não pode ser lido pelo servidor.', 'woocommerce-inter-pix' ) );
		}

		return true;
	}

	/**
	 * Creates or updates an immediate Pix charge for an order.
	 *
	 * @param WC_Order $order Order.
	 * @return array<string,mixed>|WP_Error
	 */
	public function create_charge( $order ) {
		$txid    = $this->generate_txid( $order );
		$payload = array(
			'calendario'        => array(
				'expiracao' => max( 60, absint( $this->settings['expiration_minutes'] ) * MINUTE_IN_SECONDS ),
			),
			'valor'             => array(
				'original' => wc_format_decimal( $order->get_total(), 2 ),
			),
			'chave'             => $this->settings['pix_key'],
			'solicitacaoPagador' => sprintf(
				/* translators: %s: WooCommerce order number. */
				__( 'Pagamento do pedido %s', 'woocommerce-inter-pix' ),
				$order->get_order_number()
			),
			'infoAdicionais'    => array(
				array(
					'nome'  => __( 'Pedido', 'woocommerce-inter-pix' ),
					'valor' => (string) $order->get_order_number(),
				),
			),
		);

		$debtor = $this->get_debtor( $order );
		if ( $debtor ) {
			$payload['devedor'] = $debtor;
		}

		return $this->request( 'PUT', '/pix/v2/cob/' . rawurlencode( $txid ), 'cob.write', $payload );
	}

	/**
	 * Retrieves a Pix charge.
	 *
	 * @param string $txid Pix transaction identifier.
	 * @return array<string,mixed>|WP_Error
	 */
	public function get_charge( $txid ) {
		return $this->request( 'GET', '/pix/v2/cob/' . rawurlencode( $txid ), 'cob.read' );
	}

	/**
	 * Registers the WordPress REST callback for the configured Pix key.
	 *
	 * @param string $webhook_url Public webhook URL.
	 * @return array<string,mixed>|WP_Error
	 */
	public function register_webhook( $webhook_url ) {
		return $this->request(
			'PUT',
			'/pix/v2/webhook/' . rawurlencode( $this->settings['pix_key'] ),
			'webhook.write',
			array( 'webhookUrl' => esc_url_raw( $webhook_url ) )
		);
	}

	/**
	 * Returns a stable txid accepted by the Pix API.
	 *
	 * @param WC_Order $order Order.
	 * @return string
	 */
	private function generate_txid( $order ) {
		return 'WC' . strtoupper( substr( hash( 'sha256', home_url( '/' ) . '|' . $order->get_id() ), 0, 30 ) );
	}

	/**
	 * Builds optional debtor data from common Brazilian checkout fields.
	 *
	 * @param WC_Order $order Order.
	 * @return array<string,string>
	 */
	private function get_debtor( $order ) {
		$cpf = $this->get_first_order_meta( $order, array( '_billing_cpf', 'billing_cpf', '_cpf' ) );
		if ( 11 === strlen( $cpf ) ) {
			return array(
				'cpf'  => $cpf,
				'nome' => $this->get_billing_name( $order ),
			);
		}

		$cnpj = $this->get_first_order_meta( $order, array( '_billing_cnpj', 'billing_cnpj', '_cnpj' ) );
		if ( 14 === strlen( $cnpj ) ) {
			return array(
				'cnpj' => $cnpj,
				'nome' => $this->get_billing_name( $order ),
			);
		}

		return array();
	}

	/**
	 * Returns the first normalized tax id stored by checkout plugins.
	 *
	 * @param WC_Order       $order Order.
	 * @param array<int,string> $keys Meta keys.
	 * @return string
	 */
	private function get_first_order_meta( $order, $keys ) {
		foreach ( $keys as $key ) {
			$value = preg_replace( '/\D+/', '', (string) $order->get_meta( $key ) );
			if ( $value ) {
				return $value;
			}
		}

		return '';
	}

	/**
	 * Returns a debtor name suitable for the API.
	 *
	 * @param WC_Order $order Order.
	 * @return string
	 */
	private function get_billing_name( $order ) {
		$name = trim( $order->get_formatted_billing_full_name() );
		return '' === $name ? __( 'Cliente WooCommerce', 'woocommerce-inter-pix' ) : $name;
	}

	/**
	 * Executes an authenticated Pix API request.
	 *
	 * @param string                   $method HTTP method.
	 * @param string                   $path API path.
	 * @param string                   $scope OAuth scope.
	 * @param array<string,mixed>|null $payload Optional JSON payload.
	 * @return array<string,mixed>|WP_Error
	 */
	private function request( $method, $path, $scope, $payload = null ) {
		$configuration = $this->validate_configuration();
		if ( is_wp_error( $configuration ) ) {
			return $configuration;
		}

		$token = $this->get_access_token( $scope );
		if ( is_wp_error( $token ) ) {
			return $token;
		}

		$headers = array(
			'Authorization: Bearer ' . $token,
			'Content-Type: application/json',
			'Accept: application/json',
			'User-Agent: WooCommerce-Inter-Pix/' . WCIP_VERSION,
		);

		if ( ! empty( $this->settings['account'] ) ) {
			$headers[] = 'x-conta-corrente: ' . $this->settings['account'];
		}

		return $this->curl_request( $method, $this->get_base_url() . $path, $headers, null === $payload ? null : wp_json_encode( $payload ), $path );
	}

	/**
	 * Gets and caches an OAuth token for one scope.
	 *
	 * @param string $scope OAuth scope.
	 * @return string|WP_Error
	 */
	private function get_access_token( $scope ) {
		$transient_key = 'wcip_token_' . md5( $this->get_base_url() . '|' . $this->settings['client_id'] . '|' . $scope );
		$cached        = get_transient( $transient_key );
		if ( is_string( $cached ) && '' !== $cached ) {
			return $cached;
		}

		$headers = array(
			'Content-Type: application/x-www-form-urlencoded',
			'Accept: application/json',
			'User-Agent: WooCommerce-Inter-Pix/' . WCIP_VERSION,
		);
		$body    = http_build_query(
			array(
				'client_id'     => $this->settings['client_id'],
				'client_secret' => $this->settings['client_secret'],
				'grant_type'    => 'client_credentials',
				'scope'         => $scope,
			),
			'',
			'&'
		);

		$response = $this->curl_request( 'POST', $this->get_base_url() . '/oauth/v2/token', $headers, $body, '/oauth/v2/token' );
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		if ( empty( $response['access_token'] ) ) {
			return new WP_Error( 'wcip_missing_token', __( 'O Banco Inter não retornou um token de acesso.', 'woocommerce-inter-pix' ) );
		}

		$expires_in = isset( $response['expires_in'] ) ? absint( $response['expires_in'] ) : HOUR_IN_SECONDS;
		set_transient( $transient_key, sanitize_text_field( $response['access_token'] ), max( 60, $expires_in - 60 ) );

		return sanitize_text_field( $response['access_token'] );
	}

	/**
	 * Performs one mTLS cURL request.
	 *
	 * @param string      $method HTTP method.
	 * @param string      $url Absolute URL.
	 * @param array<int,string> $headers Request headers.
	 * @param string|null $body Request body.
	 * @param string      $log_path Sanitized path used for logs.
	 * @return array<string,mixed>|WP_Error
	 */
	private function curl_request( $method, $url, $headers, $body, $log_path ) {
		$curl = curl_init();
		curl_setopt_array(
			$curl,
			array(
				CURLOPT_URL            => $url,
				CURLOPT_CUSTOMREQUEST  => $method,
				CURLOPT_RETURNTRANSFER => true,
				CURLOPT_CONNECTTIMEOUT => 10,
				CURLOPT_TIMEOUT        => 30,
				CURLOPT_FOLLOWLOCATION => false,
				CURLOPT_HTTPHEADER     => $headers,
				CURLOPT_SSLCERT        => $this->settings['certificate_path'],
				CURLOPT_SSLKEY         => $this->settings['private_key_path'],
			)
		);

		if ( null !== $body ) {
			curl_setopt( $curl, CURLOPT_POSTFIELDS, $body );
		}

		if ( ! empty( $this->settings['private_key_password'] ) ) {
			curl_setopt( $curl, CURLOPT_KEYPASSWD, $this->settings['private_key_password'] );
		}

		$response_body = curl_exec( $curl );
		$status        = (int) curl_getinfo( $curl, CURLINFO_RESPONSE_CODE );
		$curl_error    = curl_error( $curl );
		curl_close( $curl );

		$this->log( 'debug', sprintf( '%s %s retornou HTTP %d.', $method, $log_path, $status ) );

		if ( false === $response_body ) {
			$this->log( 'error', sprintf( '%s %s falhou: %s', $method, $log_path, $curl_error ) );
			return new WP_Error( 'wcip_connection_error', __( 'Não foi possível conectar à API Pix do Banco Inter. Confira o certificado e tente novamente.', 'woocommerce-inter-pix' ) );
		}

		$data = '' === $response_body ? array() : json_decode( $response_body, true );
		if ( ! is_array( $data ) ) {
			$data = array();
		}

		if ( $status < 200 || $status >= 300 ) {
			$message = $this->get_api_error_message( $data, $status );
			$this->log( 'error', sprintf( '%s %s retornou HTTP %d: %s', $method, $log_path, $status, $message ) );
			return new WP_Error( 'wcip_api_error', $message, array( 'status' => $status ) );
		}

		return $data;
	}

	/**
	 * Extracts a readable API error without logging credentials.
	 *
	 * @param array<string,mixed> $data Response data.
	 * @param int                 $status HTTP status.
	 * @return string
	 */
	private function get_api_error_message( $data, $status ) {
		$parts = array();
		foreach ( array( 'title', 'detail', 'message' ) as $key ) {
			if ( ! empty( $data[ $key ] ) && is_scalar( $data[ $key ] ) ) {
				$parts[] = sanitize_text_field( (string) $data[ $key ] );
			}
		}

		if ( ! empty( $data['violacoes'] ) && is_array( $data['violacoes'] ) ) {
			foreach ( $data['violacoes'] as $violation ) {
				if ( is_array( $violation ) && ! empty( $violation['razao'] ) ) {
					$parts[] = sanitize_text_field( (string) $violation['razao'] );
				}
			}
		}

		return $parts
			? implode( ' ', array_unique( $parts ) )
			: sprintf(
				/* translators: %d: HTTP status code. */
				__( 'A API Pix do Banco Inter recusou a operação (HTTP %d).', 'woocommerce-inter-pix' ),
				$status
			);
	}

	/**
	 * Returns the selected Inter API host.
	 *
	 * @return string
	 */
	private function get_base_url() {
		return 'production' === $this->settings['environment']
			? 'https://cdpj.partners.bancointer.com.br'
			: 'https://cdpj-sandbox.partners.uatinter.co';
	}

	/**
	 * Writes an opt-in WooCommerce log line.
	 *
	 * @param string $level Log level.
	 * @param string $message Message.
	 * @return void
	 */
	private function log( $level, $message ) {
		if ( 'yes' !== $this->settings['debug'] || ! $this->logger ) {
			return;
		}

		$this->logger->log( $level, $message, array( 'source' => 'woocommerce-inter-pix' ) );
	}
}

