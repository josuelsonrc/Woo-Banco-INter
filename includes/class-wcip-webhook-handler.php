<?php
/**
 * REST webhook and payment status synchronization.
 *
 * @package WooCommerce_Inter_Pix
 */

defined( 'ABSPATH' ) || exit;

/**
 * Handles Pix callbacks and scheduled checks.
 */
class WCIP_Webhook_Handler {

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
		add_action( 'wcip_check_payment_status', array( __CLASS__, 'check_payment_status' ) );
	}

	/**
	 * Registers public REST routes.
	 *
	 * @return void
	 */
	public static function register_routes() {
		register_rest_route(
			'wcip/v1',
			'/webhook/inter',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'receive_webhook' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			'wcip/v1',
			'/orders/(?P<id>\d+)/status',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_public_order_status' ),
				'permission_callback' => array( __CLASS__, 'can_view_order_status' ),
				'args'                => array(
					'id'  => array(
						'sanitize_callback' => 'absint',
					),
					'key' => array(
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);
	}

	/**
	 * Receives webhook notifications and verifies each charge with Inter.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function receive_webhook( $request ) {
		$payload = $request->get_json_params();
		$items   = isset( $payload['pix'] ) && is_array( $payload['pix'] ) ? $payload['pix'] : array();

		if ( ! $items ) {
			return new WP_REST_Response( array( 'message' => 'Payload Pix vazio.' ), 400 );
		}

		$processed = 0;
		foreach ( $items as $item ) {
			$txid = is_array( $item ) && isset( $item['txid'] ) ? (string) $item['txid'] : '';
			if ( ! preg_match( '/^[A-Za-z0-9]{26,35}$/', $txid ) ) {
				continue;
			}

			$order = self::find_order_by_txid( $txid );
			if ( ! $order ) {
				continue;
			}

			self::refresh_order( $order, is_array( $item ) ? $item : array() );
			++$processed;
		}

		return new WP_REST_Response( array( 'processed' => $processed ), 200 );
	}

	/**
	 * Checks whether an order status URL includes its private order key.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return bool
	 */
	public static function can_view_order_status( $request ) {
		$order = wc_get_order( absint( $request['id'] ) );
		return $order && hash_equals( (string) $order->get_order_key(), (string) $request['key'] );
	}

	/**
	 * Returns local payment state for the thank-you page poller.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function get_public_order_status( $request ) {
		$order = wc_get_order( absint( $request['id'] ) );
		if ( ! $order ) {
			return new WP_REST_Response( array( 'status' => 'not-found' ), 404 );
		}

		$status = $order->is_paid() ? 'paid' : 'pending';
		if ( ! $order->is_paid() && self::is_expired( $order ) ) {
			$status = 'expired';
		}

		return new WP_REST_Response(
			array(
				'status' => $status,
				'label'  => self::get_public_status_label( $status ),
			),
			200
		);
	}

	/**
	 * Schedules an API status refresh.
	 *
	 * @param int $order_id Order ID.
	 * @param int $delay Delay in seconds.
	 * @return void
	 */
	public static function schedule_status_check( $order_id, $delay = 120 ) {
		$args = array( absint( $order_id ) );

		if ( function_exists( 'as_schedule_single_action' ) ) {
			if ( ! function_exists( 'as_next_scheduled_action' ) || ! as_next_scheduled_action( 'wcip_check_payment_status', $args, 'woocommerce-inter-pix' ) ) {
				as_schedule_single_action( time() + absint( $delay ), 'wcip_check_payment_status', $args, 'woocommerce-inter-pix' );
			}
			return;
		}

		if ( ! wp_next_scheduled( 'wcip_check_payment_status', $args ) ) {
			wp_schedule_single_event( time() + absint( $delay ), 'wcip_check_payment_status', $args );
		}
	}

	/**
	 * Scheduled Action Scheduler or WP-Cron callback.
	 *
	 * @param int $order_id Order ID.
	 * @return void
	 */
	public static function check_payment_status( $order_id ) {
		$order = wc_get_order( absint( $order_id ) );
		if ( ! $order || 'inter_pix' !== $order->get_payment_method() || $order->is_paid() ) {
			return;
		}

		if ( self::is_expired( $order ) ) {
			self::expire_order( $order );
			return;
		}

		if ( ! self::refresh_order( $order ) ) {
			self::schedule_status_check( $order->get_id(), 180 );
		}
	}

	/**
	 * Verifies a charge directly with the Inter API and updates the order.
	 *
	 * @param WC_Order           $order Order.
	 * @param array<string,mixed> $webhook_pix Optional webhook transaction.
	 * @return bool True when a terminal state was reached.
	 */
	private static function refresh_order( $order, $webhook_pix = array() ) {
		$txid = (string) $order->get_meta( '_wcip_txid' );
		if ( '' === $txid ) {
			return false;
		}

		$gateway = self::get_gateway();
		if ( ! $gateway ) {
			return false;
		}

		$response = $gateway->get_api_client()->get_charge( $txid );
		if ( is_wp_error( $response ) ) {
			$order->add_order_note( sprintf( __( 'Pix Banco Inter: falha ao consultar a cobrança: %s', 'woocommerce-inter-pix' ), $response->get_error_message() ) );
			self::schedule_status_check( $order->get_id(), 180 );
			return false;
		}

		$status = isset( $response['status'] ) ? sanitize_text_field( $response['status'] ) : '';
		$order->update_meta_data( '_wcip_inter_status', $status );

		if ( 'CONCLUIDA' === $status ) {
			$transaction_id = self::get_transaction_id( $response, $webhook_pix, $txid );
			$order->payment_complete( $transaction_id );
			$order->add_order_note( __( 'Pagamento Pix confirmado pelo Banco Inter.', 'woocommerce-inter-pix' ) );
			$order->save();
			return true;
		}

		if ( in_array( $status, array( 'REMOVIDA_PELO_USUARIO_RECEBEDOR', 'REMOVIDA_PELO_PSP' ), true ) ) {
			$order->update_status( 'cancelled', __( 'Cobrança Pix removida no Banco Inter.', 'woocommerce-inter-pix' ) );
			$order->save();
			return true;
		}

		$order->save();
		self::schedule_status_check( $order->get_id(), 180 );
		return false;
	}

	/**
	 * Finds an order without querying WordPress posts directly, preserving HPOS compatibility.
	 *
	 * @param string $txid Pix transaction identifier.
	 * @return WC_Order|false
	 */
	private static function find_order_by_txid( $txid ) {
		$orders = wc_get_orders(
			array(
				'limit'      => 1,
				'return'     => 'objects',
				'meta_query' => array(
					array(
						'key'   => '_wcip_txid',
						'value' => $txid,
					),
				),
			)
		);

		return $orders ? $orders[0] : false;
	}

	/**
	 * Returns a configured gateway instance.
	 *
	 * @return WC_Gateway_Inter_Pix|false
	 */
	private static function get_gateway() {
		if ( ! function_exists( 'WC' ) || ! WC()->payment_gateways() ) {
			return false;
		}

		$gateways = WC()->payment_gateways()->payment_gateways();
		return isset( $gateways['inter_pix'] ) ? $gateways['inter_pix'] : false;
	}

	/**
	 * Extracts the Inter end-to-end id when available.
	 *
	 * @param array<string,mixed> $response API response.
	 * @param array<string,mixed> $webhook_pix Webhook item.
	 * @param string              $fallback Fallback transaction id.
	 * @return string
	 */
	private static function get_transaction_id( $response, $webhook_pix, $fallback ) {
		if ( ! empty( $webhook_pix['endToEndId'] ) ) {
			return sanitize_text_field( $webhook_pix['endToEndId'] );
		}

		if ( ! empty( $response['pix'][0]['endToEndId'] ) ) {
			return sanitize_text_field( $response['pix'][0]['endToEndId'] );
		}

		return $fallback;
	}

	/**
	 * Checks the locally stored expiration timestamp.
	 *
	 * @param WC_Order $order Order.
	 * @return bool
	 */
	private static function is_expired( $order ) {
		$expiration = absint( $order->get_meta( '_wcip_expiration_at' ) );
		return $expiration && time() >= $expiration;
	}

	/**
	 * Cancels an unpaid expired Pix order.
	 *
	 * @param WC_Order $order Order.
	 * @return void
	 */
	private static function expire_order( $order ) {
		if ( ! $order->is_paid() && $order->has_status( array( 'pending', 'on-hold', 'failed' ) ) ) {
			$order->update_status( 'cancelled', __( 'Cobrança Pix expirada sem confirmação de pagamento.', 'woocommerce-inter-pix' ) );
		}
	}

	/**
	 * Public localized status label.
	 *
	 * @param string $status Public status.
	 * @return string
	 */
	private static function get_public_status_label( $status ) {
		if ( 'paid' === $status ) {
			return __( 'Pagamento confirmado.', 'woocommerce-inter-pix' );
		}

		if ( 'expired' === $status ) {
			return __( 'Esta cobrança Pix expirou.', 'woocommerce-inter-pix' );
		}

		return __( 'Aguardando confirmação do pagamento.', 'woocommerce-inter-pix' );
	}
}
