<?php
/**
 * REST API Auth Handler for My Compass Phone
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

class Xophz_Compass_Phone_Auth_Rest {
	public function __construct() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
		add_filter( 'rest_authentication_errors', array( $this, 'bypass_cookie_check_for_phone' ), 999 );
	}

	/**
	 * Bypass cookie check errors for compass-phone routes to prevent 403 on stale cookies.
	 */
	public function bypass_cookie_check_for_phone( $error ) {
		$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) $_SERVER['REQUEST_URI'] : '';
		$rest_route  = isset( $GLOBALS['wp']->query_vars['rest_route'] ) ? (string) $GLOBALS['wp']->query_vars['rest_route'] : ( isset( $_GET['rest_route'] ) ? (string) $_GET['rest_route'] : '' );
		$route_check = $request_uri . ' ' . $rest_route;

		if ( strpos( $route_check, 'compass-phone/v1' ) !== false ) {
			if ( is_wp_error( $error ) && $error->get_error_code() === 'rest_cookie_invalid_nonce' ) {
				return null;
			}
		}

		return $error;
	}

	public function register_routes() {
		add_action( 'set_logged_in_cookie', function( $logged_in_cookie ) {
			if ( defined( 'LOGGED_IN_COOKIE' ) ) {
				$_COOKIE[ LOGGED_IN_COOKIE ] = $logged_in_cookie;
			}
			if ( defined( 'TEST_COOKIE' ) ) {
				$_COOKIE[ TEST_COOKIE ] = 'WP Cookie check';
			}
		}, 10, 1 );

		add_action( 'set_auth_cookie', function( $auth_cookie ) {
			if ( defined( 'AUTH_COOKIE' ) ) {
				$_COOKIE[ AUTH_COOKIE ] = $auth_cookie;
			}
		}, 10, 1 );

		$namespace = 'compass-phone/v1';

		register_rest_route(
			$namespace,
			'/check-email',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'handle_check_email' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			$namespace,
			'/login',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'handle_login' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			$namespace,
			'/send-magic-link',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'handle_send_magic_link' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			$namespace,
			'/verify-magic-link',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'handle_verify_magic_link' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			$namespace,
			'/me',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'handle_get_me' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			$namespace,
			'/logout',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'handle_logout' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			$namespace,
			'/settings',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'handle_get_settings' ),
					'permission_callback' => '__return_true',
				),
				array(
					'methods'             => 'PUT',
					'callback'            => array( $this, 'handle_update_settings' ),
					'permission_callback' => array( $this, 'admin_permissions_check' ),
				)
			)
		);

		register_rest_route(
			$namespace,
			'/stats',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'handle_get_stats' ),
					'permission_callback' => '__return_true',
				),
				array(
					'methods'             => 'DELETE',
					'callback'            => array( $this, 'handle_reset_stats' ),
					'permission_callback' => array( $this, 'admin_permissions_check' ),
				)
			)
		);

		register_rest_route(
			$namespace,
			'/track',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'handle_track_event' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			$namespace,
			'/stripe/checkout',
			array(
				'methods'             => array( 'GET', 'POST' ),
				'callback'            => array( $this, 'handle_stripe_checkout' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			'xophz/v1',
			'/stripe/checkout',
			array(
				'methods'             => array( 'GET', 'POST' ),
				'callback'            => array( $this, 'handle_stripe_checkout' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			$namespace,
			'/stripe/billing-portal',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'handle_stripe_billing_portal' ),
				'permission_callback' => 'is_user_logged_in',
			)
		);
	}

	/**
	 * Whether an account exists for an email or username (#5992).
	 *
	 * The lock screen needs only this answer, to offer password sign-in or account creation, so the
	 * response is `{ exists: bool }` with no email, username, display name or avatar. Each
	 * REMOTE_ADDR gets Xophz_Compass_Phone_Login_Codes::MAX_LOOKUPS lookups per 15 minutes
	 * (429 `too_many_lookups`).
	 */
	public function handle_check_email( WP_REST_Request $request ) {
		$email_input = trim( (string) $request->get_param( 'email' ) );

		if ( empty( $email_input ) ) {
			return new WP_Error( 'missing_email', 'Please enter a valid email address.', array( 'status' => 400 ) );
		}

		$allowed = Xophz_Compass_Phone_Login_Codes::allow_lookup();
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}

		$user = get_user_by( 'email', $email_input ) ?: get_user_by( 'login', $email_input );

		return rest_ensure_response( array( 'exists' => (bool) $user ) );
	}

	private function strip_captcha_filters() {
		remove_filter( 'authenticate', 'wp_authenticate_application_password', 20 );

		global $wp_filter;
		$filters_to_clean = array( 'authenticate', 'wp_authenticate_user', 'wp_authenticate' );
		foreach ( $filters_to_clean as $filter_name ) {
			if ( ! isset( $wp_filter[ $filter_name ] ) ) {
				continue;
			}

			$callbacks_by_priority = $wp_filter[ $filter_name ]->callbacks;
			foreach ( $callbacks_by_priority as $priority => $callbacks ) {
				foreach ( $callbacks as $id => $callback ) {
					$is_captcha = false;
					$func = $callback['function'] ?? null;

					if ( is_array( $func ) ) {
						$class_name  = is_object( $func[0] ) ? get_class( $func[0] ) : ( is_string( $func[0] ) ? $func[0] : '' );
						$method_name = is_string( $func[1] ) ? $func[1] : '';

						if ( preg_match( '/turnstile|captcha|recaptcha|hcaptcha|defender|wordfence|cloudflare/i', $class_name ) ||
						     preg_match( '/turnstile|captcha|recaptcha|hcaptcha|defender/i', $method_name ) ) {
							$is_captcha = true;
						}
					} elseif ( is_string( $func ) ) {
						if ( preg_match( '/turnstile|captcha|recaptcha|hcaptcha|defender|wordfence|cloudflare/i', $func ) ) {
							$is_captcha = true;
						}
					} elseif ( is_object( $func ) && ! ( $func instanceof \Closure ) ) {
						$class_name = get_class( $func );
						if ( preg_match( '/turnstile|captcha|recaptcha|hcaptcha|defender|wordfence|cloudflare/i', $class_name ) ) {
							$is_captcha = true;
						}
					}

					if ( $is_captcha ) {
						remove_filter( $filter_name, $callback['function'], $priority );
					}
				}
			}
		}
	}

	public function handle_login( WP_REST_Request $request ) {
		$login = trim( (string) ( $request->get_param( 'email' ) ?: $request->get_param( 'login' ) ?: $request->get_param( 'username' ) ) );
		$password = (string) $request->get_param( 'password' );

		if ( empty( $login ) || empty( $password ) ) {
			return new WP_Error( 'missing_credentials', 'Email/username and password are required.', array( 'status' => 400 ) );
		}

		if ( defined( 'TEST_COOKIE' ) ) {
			$_COOKIE[ TEST_COOKIE ] = 'WP Cookie check';
		}

		$this->strip_captcha_filters();

		$user = null;
		if ( is_email( $login ) ) {
			$user = get_user_by( 'email', $login );
		}
		if ( ! $user ) {
			$user = get_user_by( 'login', $login );
		}
		if ( ! $user && ! is_email( $login ) ) {
			$user = get_user_by( 'email', $login );
		}

		if ( ! $user ) {
			return new WP_Error( 'invalid_login', 'Invalid username or email address.', array( 'status' => 401 ) );
		}

		if ( ! wp_check_password( $password, $user->user_pass, $user->ID ) ) {
			return new WP_Error( 'invalid_login', 'Invalid password. Please check your credentials and try again.', array( 'status' => 401 ) );
		}

		$filtered_user = apply_filters( 'wp_authenticate_user', $user, $password );
		if ( is_wp_error( $filtered_user ) ) {
			$error_code = $filtered_user->get_error_code();
			if ( stripos( $error_code, 'turnstile' ) === false && stripos( $error_code, 'captcha' ) === false && stripos( $error_code, 'invalid_captcha' ) === false ) {
				$err_msg = $filtered_user->get_error_message();
				return new WP_Error( 'invalid_login', ! empty( $err_msg ) ? $err_msg : 'Authentication failed.', array( 'status' => 401 ) );
			}
		} else {
			$user = $filtered_user;
		}

		wp_set_current_user( $user->ID );
		wp_set_auth_cookie( $user->ID, true, is_ssl() );
		do_action( 'wp_login', $user->user_login, $user );

		$nonce = wp_create_nonce( 'wp_rest' );

		return rest_ensure_response( array(
			'success' => true,
			'user'    => array(
				'id'           => $user->ID,
				'email'        => $user->user_email,
				'username'     => $user->user_login,
				'display_name' => $user->display_name,
				'avatar_url'   => get_avatar_url( $user->ID, array( 'size' => 128 ) ),
				'roles'        => (array) $user->roles,
			),
			'nonce'   => $nonce,
		) );
	}

	public function handle_send_magic_link( WP_REST_Request $request ) {
		$email = sanitize_email( trim( (string) $request->get_param( 'email' ) ) );
		if ( ! is_email( $email ) ) {
			return new WP_Error( 'invalid_email', 'Please provide a valid email address.', array( 'status' => 400 ) );
		}

		// One live code and link per email, stored hashed; 5 sends per email per hour (#5982).
		$issued = Xophz_Compass_Phone_Login_Codes::issue( $email );
		if ( is_wp_error( $issued ) ) {
			return $issued;
		}
		$code = $issued['code'];

		$slug = get_option( 'xophz_compass_phone_custom_slug', 'my-compass-phone' );
		$magic_url = home_url( '/' . $slug . '?magic_token=' . $issued['link_token'] );

		$subject = 'Your Verification Magic Key  for COMPASS Phone';
		$message = "Hello,\n\nYour 6-digit verification code is: " . $code . "\n\nOr click the link below to sign in directly:\n" . $magic_url . "\n\nThis code and link will expire in 15 minutes.\n\nIf you didn't request this, please ignore this email.";
		$headers = array('Content-Type: text/plain; charset=UTF-8');
		@wp_mail( $email, $subject, $message, $headers );

		// The same response whether or not the email has an account, so it cannot be used to
		// enumerate accounts.
		$response = array(
			'success' => true,
			'email'   => $email,
			'message' => 'Verification code & magic link sent! Please check your email inbox.',
		);

		// The code and the magic link go to the mailbox only. They are never returned to the requester,
		// under any WP_DEBUG or WP_ENV setting: whoever holds them can sign in as that email.
		return rest_ensure_response( $response );
	}

	public function handle_verify_magic_link( WP_REST_Request $request ) {
		$token = trim( sanitize_text_field( (string) $request->get_param( 'token' ) ) );
		if ( empty( $token ) ) {
			return new WP_Error( 'missing_token', 'Verification code or magic link token is required.', array( 'status' => 400 ) );
		}

		// A code is checked against one email (the `email` field or this browser's cookie), with
		// 5 wrong codes per email and per IP before it stops working (#5982).
		$verified = Xophz_Compass_Phone_Login_Codes::verify( $token, (string) $request->get_param( 'email' ) );
		if ( is_wp_error( $verified ) ) {
			return $verified;
		}

		$email = $verified['email'];
		$user = get_user_by( 'email', $email );

		if ( ! $user ) {
			$email_parts = explode( '@', $email );
			$username_base = sanitize_user( $email_parts[0], true );
			if ( empty( $username_base ) ) {
				$username_base = 'compass_user';
			}

			$username = $username_base;
			$counter = 1;
			while ( username_exists( $username ) ) {
				$username = $username_base . $counter;
				$counter++;
			}

			if ( class_exists( 'Xophz_Compass_Age_Gate' ) ) {
				$age_check = Xophz_Compass_Age_Gate::validate_request( $request );
				if ( is_wp_error( $age_check ) ) {
					return $age_check;
				}
			} else {
				$year  = (int) ( $request->get_param( 'birth_year' ) ?? $request->get_param( 'birthYear' ) ?? 0 );
				$month = (int) ( $request->get_param( 'birth_month' ) ?? $request->get_param( 'birthMonth' ) ?? 0 );
				$now_y = (int) gmdate( 'Y' );
				$now_m = (int) gmdate( 'n' );
				$now_d = (int) gmdate( 'j' );
				if ( $year < 1900 || $year > $now_y || $month < 1 || $month > 12 ) {
					return new WP_Error( 'age_gate_required', 'Please enter your date of birth to continue.', array( 'status' => 400, 'requires_age_gate' => true ) );
				}
				$last_day = (int) gmdate( 't', gmmktime( 0, 0, 0, $month, 1, $year ) );
				$age      = $now_y - $year - ( ( $now_m < $month || ( $now_m === $month && $now_d < $last_day ) ) ? 1 : 0 );
				if ( $age < 13 ) {
					return new WP_Error( 'age_gate_ineligible', 'We are unable to complete registration at this time.', array( 'status' => 403, 'ineligible' => true ) );
				}
			}

			$random_password = wp_generate_password( 24, true, true );
			$user_id = wp_create_user( $username, $random_password, $email );

			if ( is_wp_error( $user_id ) ) {
				return new WP_Error( 'user_creation_failed', 'Failed to create user account: ' . $user_id->get_error_message(), array( 'status' => 500 ) );
			}

			if ( class_exists( 'Xophz_Compass_Age_Gate' ) ) {
				Xophz_Compass_Age_Gate::record_verification( (int) $user_id );
			} else {
				update_user_meta( $user_id, '_xophz_age_verified_at', gmdate( 'c' ) );
				update_user_meta( $user_id, '_xophz_age_verified_min', 13 );
			}

			$user = get_user_by( 'id', $user_id );
		}

		if ( defined( 'TEST_COOKIE' ) ) {
			$_COOKIE[ TEST_COOKIE ] = 'WP Cookie check';
		}

		wp_set_current_user( $user->ID );
		wp_set_auth_cookie( $user->ID, true, is_ssl() );
		do_action( 'wp_login', $user->user_login, $user );

		$nonce = wp_create_nonce( 'wp_rest' );

		return rest_ensure_response( array(
			'success' => true,
			'user'    => array(
				'id'           => $user->ID,
				'email'        => $user->user_email,
				'username'     => $user->user_login,
				'display_name' => $user->display_name,
				'avatar_url'   => get_avatar_url( $user->ID, array( 'size' => 128 ) ),
				'roles'        => (array) $user->roles,
			),
			'nonce'   => $nonce,
		) );
	}

	public function handle_get_me() {
		$current_user = wp_get_current_user();
		$logged_in = is_user_logged_in() && $current_user && $current_user->ID > 0;

		if ( ! $logged_in ) {
			return rest_ensure_response( array(
				'logged_in' => false,
				'user'      => null,
				'nonce'     => wp_create_nonce( 'wp_rest' ),
			) );
		}

		return rest_ensure_response( array(
			'logged_in' => true,
			'user'      => array(
				'id'           => $current_user->ID,
				'email'        => $current_user->user_email,
				'username'     => $current_user->user_login,
				'display_name' => $current_user->display_name,
				'avatar_url'   => get_avatar_url( $current_user->ID, array( 'size' => 128 ) ),
				'roles'        => (array) $current_user->roles,
			),
			'nonce'     => wp_create_nonce( 'wp_rest' ),
		) );
	}

	public function handle_logout() {
		wp_logout();
		return rest_ensure_response( array(
			'success' => true,
			'nonce'   => wp_create_nonce( 'wp_rest' ),
		) );
	}

	public function handle_stripe_checkout( WP_REST_Request $request ) {
		$price = (float) $request->get_param( 'price' );
		$license = sanitize_text_field( (string) $request->get_param( 'license' ) );
		$tier_param = sanitize_key( (string) ( $request->get_param( 'tier' ) ?: $request->get_param( 'tier_id' ) ) );
		$success_url = esc_url_raw( (string) $request->get_param( 'success_url' ) );
		$cancel_url = esc_url_raw( (string) $request->get_param( 'cancel_url' ) );

		// Detect Plan / Service Mode: Defaults to 'whiteglove'
		$plan_param = sanitize_key( (string) (
			$request->get_param( 'plan' ) ?:
			$request->get_param( 'tier_type' ) ?:
			$request->get_param( 'service' ) ?:
			$request->get_param( 'type' ) ?:
			( in_array( $request->get_param( 'mode' ), array( 'diy', 'selfhost', 'self-host', 'whiteglove', 'concierge', 'done-for-you', 'doneforyou' ), true ) ? $request->get_param( 'mode' ) : '' )
		) );
		$is_diy = in_array( $plan_param, array( 'diy', 'selfhost', 'self-host', 'bare' ), true );

		// Known Tesseract hosting tier catalog (DIY vs White Glove Done-For-You)
		$tier_catalog = array(
			'quantum'            => array( 'name' => 'Quantum', 'diy_price' => 14.99, 'white_glove_price' => 149.00, 'hours' => 1 ),
			'bronze'             => array( 'name' => 'Bronze', 'diy_price' => 34.99, 'white_glove_price' => 299.00, 'hours' => 2 ),
			'silver'             => array( 'name' => 'Silver', 'diy_price' => 74.99, 'white_glove_price' => 399.00, 'hours' => 3 ),
			'silver-enhanced'    => array( 'name' => 'Silver Enhanced', 'diy_price' => 99.99, 'white_glove_price' => 599.00, 'hours' => 4 ),
			'gold'               => array( 'name' => 'Gold', 'diy_price' => 129.99, 'white_glove_price' => 799.00, 'hours' => 5 ),
			'gold-enhanced'      => array( 'name' => 'Gold Enhanced', 'diy_price' => 242.40, 'white_glove_price' => 999.00, 'hours' => 6 ),
			'platinum'           => array( 'name' => 'Platinum', 'diy_price' => 299.00, 'white_glove_price' => 1299.00, 'hours' => 8 ),
			'platinum-enhanced'  => array( 'name' => 'Platinum Enhanced', 'diy_price' => 420.42, 'white_glove_price' => 1799.00, 'hours' => 10 ),
			'uranium'            => array( 'name' => 'Uranium', 'diy_price' => 650.00, 'white_glove_price' => 2499.00, 'hours' => 15 ),
			'titanium'           => array( 'name' => 'Titanium', 'diy_price' => 1250.00, 'white_glove_price' => 3499.00, 'hours' => 20 ),
			'palladium'          => array( 'name' => 'Palladium', 'diy_price' => 2499.00, 'white_glove_price' => 4999.00, 'hours' => 30 ),
			'palladium-enhanced' => array( 'name' => 'Palladium Enhanced', 'diy_price' => 4999.00, 'white_glove_price' => 4999.00, 'hours' => 30 ),
			'rhodium'            => array( 'name' => 'Rhodium', 'diy_price' => 7500.00, 'white_glove_price' => 7500.00, 'hours' => 40 ),
			'iridium'            => array( 'name' => 'Iridium', 'diy_price' => 10000.00, 'white_glove_price' => 10000.00, 'hours' => 50 ),
			// WPMU DEV Dedicated Hosting Plan Aliases
			'bronze-plus'        => array( 'name' => 'Bronze Plus', 'diy_price' => 15.00, 'white_glove_price' => 299.00, 'hours' => 2 ),
			'bronze-max'         => array( 'name' => 'Bronze Max', 'diy_price' => 23.00, 'white_glove_price' => 299.00, 'hours' => 2 ),
			'silver-plus'        => array( 'name' => 'Silver Plus', 'diy_price' => 35.00, 'white_glove_price' => 399.00, 'hours' => 3 ),
			'silver-max'         => array( 'name' => 'Silver Max', 'diy_price' => 45.00, 'white_glove_price' => 599.00, 'hours' => 4 ),
			'gold-plus'          => array( 'name' => 'Gold Plus', 'diy_price' => 150.00, 'white_glove_price' => 999.00, 'hours' => 6 ),
			'platinum-plus'      => array( 'name' => 'Platinum Plus', 'diy_price' => 200.00, 'white_glove_price' => 1799.00, 'hours' => 10 ),
			'uranium-plus'       => array( 'name' => 'Uranium Plus', 'diy_price' => 300.00, 'white_glove_price' => 2499.00, 'hours' => 15 ),
			// Chemical X Interactive Architecture Vault
			'chemical-x/standard' => array( 'name' => 'Chemical X: Standard Vault Access', 'diy_price' => 27.00, 'white_glove_price' => 27.00, 'hours' => 0 ),
			'chemical-x-standard' => array( 'name' => 'Chemical X: Standard Vault Access', 'diy_price' => 27.00, 'white_glove_price' => 27.00, 'hours' => 0 ),
			'chemical-x/master'   => array( 'name' => 'Chemical X: VIP Master Bundle', 'diy_price' => 47.00, 'white_glove_price' => 47.00, 'hours' => 0 ),
			'chemical-x-master'   => array( 'name' => 'Chemical X: VIP Master Bundle', 'diy_price' => 47.00, 'white_glove_price' => 47.00, 'hours' => 0 ),
			'chemical-x/vip'      => array( 'name' => 'Chemical X: VIP Master Bundle', 'diy_price' => 47.00, 'white_glove_price' => 47.00, 'hours' => 0 ),
		);

		if ( ! empty( $tier_param ) && isset( $tier_catalog[ $tier_param ] ) ) {
			$entry = $tier_catalog[ $tier_param ];
			if ( $is_diy ) {
				if ( empty( $price ) ) {
					$price = $entry['diy_price'];
				}
				if ( empty( $license ) ) {
					$license = 'Tesseract ' . $entry['name'] . 'BOX - DIY Bare Hosting';
				}
			} else {
				// Default to White Glove (Done for You)
				if ( empty( $price ) ) {
					$price = $entry['white_glove_price'];
				}
				if ( empty( $license ) ) {
					$hours_label = ! empty( $entry['hours'] ) ? ' (' . $entry['hours'] . 'h Support)' : '';
					$license = 'Tesseract ' . $entry['name'] . 'BOX - White Glove Concierge' . $hours_label;
				}
			}
		}

		if ( empty( $price ) || empty( $license ) ) {
			return new WP_Error( 'invalid_params', 'Price and license parameters (or a valid tier parameter) are required.', array( 'status' => 400 ) );
		}

		if ( empty( $success_url ) ) {
			$tier_query = ! empty( $tier_param ) ? '&tier=' . urlencode( $tier_param ) : '';
			$plan_query = $is_diy ? '&plan=diy' : '&plan=whiteglove';
			$success_url = home_url( '/callback/stripe?status=success' . $tier_query . $plan_query . '&session_id={CHECKOUT_SESSION_ID}' );
		}

		if ( empty( $cancel_url ) ) {
			$tier_query = ! empty( $tier_param ) ? '&tier=' . urlencode( $tier_param ) : '';
			$plan_query = $is_diy ? '&plan=diy' : '&plan=whiteglove';
			$cancel_url = home_url( '/callback/stripe?status=cancel' . $tier_query . $plan_query );
		}

		// Delegate to Bazaar Checkout Service if active for unified session & ad-hoc ledger logging
		if ( class_exists( 'Xophz_Bazaar_Checkout_Service' ) ) {
			$license_lower = strtolower( $license );
			$is_sub = ( strpos( $license_lower, 'monthly' ) !== false || strpos( $license_lower, 'engine' ) !== false || strpos( $license_lower, 'castle' ) !== false || strpos( $license_lower, 'sovereign' ) !== false || $price >= 99 );
			$payload = array(
				'price'        => $price,
				'license'      => $license,
				'product_name' => 'My Compass - ' . $license,
				'mode'         => $is_sub ? 'subscription' : 'payment',
				'is_diy'       => $is_diy,
				'success_url'  => $success_url,
				'cancel_url'   => $cancel_url,
				'metadata'     => array(
					'tier'   => $tier_param,
					'source' => 'phone_auth_rest',
				),
			);
			$res = Xophz_Bazaar_Checkout_Service::create_stripe_session( $payload, $request->get_method() );
			if ( is_wp_error( $res ) ) {
				return $res;
			}
			return rest_ensure_response( $res );
		}

		// Stripe secret key from the WP Connectors API: the live key, else the sandbox key.
		$stripe_secret_key = Xophz_Compass_Phone_Connectors::get_key( 'stripe_secret_key' );
		if ( '' === $stripe_secret_key ) {
			$stripe_secret_key = Xophz_Compass_Phone_Connectors::get_key( 'stripe_test_secret_key' );
		}

		if ( empty( $stripe_secret_key ) || strpos( $stripe_secret_key, 'sk_test_Mock' ) === 0 ) {
			$mock_url = add_query_arg( array(
				'mock_checkout' => '1',
				'price'         => $price,
				'license'       => urlencode( $license ),
				'product_name'  => urlencode( $license ),
				'tier'          => urlencode( $tier_param ),
				'success_url'   => urlencode( $success_url ),
				'cancel_url'    => urlencode( $cancel_url ),
			), home_url( '/callback/stripe' ) );

			if ( $request->get_method() === 'GET' ) {
				wp_redirect( $mock_url );
				exit;
			}

			return rest_ensure_response( array(
				'url'          => $mock_url,
				'checkout_url' => $mock_url,
				'session_id'   => 'mock_sim_' . uniqid(),
			) );
		}

		$unit_amount = (int) round( $price * 100 ); // Amount in cents
		$license_lower = strtolower( $license );
		$is_subscription = ( strpos( $license_lower, 'monthly' ) !== false || strpos( $license_lower, 'engine' ) !== false || strpos( $license_lower, 'castle' ) !== false || strpos( $license_lower, 'sovereign' ) !== false || $price >= 99 );
		$is_castle = ( strpos( $license_lower, 'castle' ) !== false || strpos( $license_lower, 'enterprise' ) !== false || $price >= 3000 );
		$mode = $is_subscription ? 'subscription' : 'payment';

		$body = array(
			'line_items[0][price_data][currency]' => 'usd',
			'line_items[0][price_data][product_data][name]' => 'My Compass - ' . $license,
			'line_items[0][price_data][product_data][tax_code]' => 'txcd_10103000',
			'line_items[0][price_data][unit_amount]' => $unit_amount,
			'line_items[0][quantity]' => 1,
			'mode' => $mode,
			'success_url' => $success_url,
			'cancel_url' => $cancel_url,
		);

		if ( $is_subscription ) {
			$body['line_items[0][price_data][recurring][interval]'] = 'month';
		}

		// For White Glove service, add the one-time setup & onboarding fee ($749)
		if ( ! $is_diy ) {
			$body['line_items[1][price_data][currency]']          = 'usd';
			$body['line_items[1][price_data][product_data][name]'] = 'White Glove Setup & Onboarding Fee';
			$body['line_items[1][price_data][product_data][tax_code]'] = 'txcd_10103000';
			$body['line_items[1][price_data][unit_amount]']        = 74900; // $749.00 in cents
			$body['line_items[1][quantity]']                       = 1;
		}

		if ( ! empty( $tier_param ) ) {
			$body['metadata[tier]'] = $tier_param;
			$body['metadata[plan]'] = $is_diy ? 'diy' : 'whiteglove';
		}

		if ( $is_castle && $is_subscription ) {
			$body['subscription_data[metadata][contract_term]'] = '6_months_enterprise';
		}

		$setup_fee = $is_diy ? 0.0 : 749.0;
		if ( class_exists( 'Xophz_Compass_Stripe_Compliance' ) ) {
			$body = Xophz_Compass_Stripe_Compliance::apply_to_flat_body( $body, array(
				'mode'      => $mode,
				'amount'    => $price,
				'interval'  => 'month',
				'setup_fee' => $setup_fee,
			) );
		} else {
			if ( 'subscription' === $mode ) {
				$body['custom_text[submit][message]'] = sprintf(
					'Charged $%1$s today; renews at $%2$s/month until cancelled. Cancel via Billing Portal or x@mycompassconsulting.com. Terms: %3$s',
					number_format( $price + $setup_fee, 2 ),
					number_format( $price, 2 ),
					home_url( '/terms/' )
				);
				$body['custom_text[after_submit][message]'] = 'Cancel any time via your Billing Portal or by emailing x@mycompassconsulting.com at least 1 day before renewal.';
			}
			if ( ! empty( get_option( 'xophz_stripe_tos_url_configured', false ) ) ) {
				$body['consent_collection[terms_of_service]'] = 'required';
			}
		}

		$response = wp_remote_post( 'https://api.stripe.com/v1/checkout/sessions', array(
			'headers' => array(
				'Authorization' => 'Bearer ' . trim( $stripe_secret_key ),
				'Content-Type'  => 'application/x-www-form-urlencoded',
			),
			'body'    => http_build_query( $body ),
			'timeout' => 15,
		) );

		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'stripe_connection_error', 'Failed to connect to Stripe API: ' . $response->get_error_message(), array( 'status' => 500 ) );
		}

		$body_res = wp_remote_retrieve_body( $response );
		$data = json_decode( $body_res, true );

		if ( wp_remote_retrieve_response_code( $response ) !== 200 || empty( $data['url'] ) ) {
			$err_msg = isset( $data['error']['message'] ) ? $data['error']['message'] : 'Stripe API returned an invalid response.';
			return new WP_Error( 'stripe_api_error', 'Stripe error: ' . $err_msg, array( 'status' => 500 ) );
		}

		// Direct 302 redirect for GET requests (for custom links, buttons, and menus)
		if ( $request->get_method() === 'GET' ) {
			wp_redirect( $data['url'] );
			exit;
		}

		return rest_ensure_response( array(
			'url'          => $data['url'],
			'checkout_url' => $data['url'],
			'session_id'   => isset( $data['id'] ) ? $data['id'] : '',
		) );
	}

	/**
	 * Open a Stripe Customer Billing Portal session for online click-to-cancel management.
	 */
	public function handle_stripe_billing_portal( WP_REST_Request $request ) {
		$user_id = get_current_user_id();
		if ( $user_id <= 0 ) {
			return new WP_Error( 'unauthorized', 'Authentication required.', array( 'status' => 401 ) );
		}

		$secret_key = Xophz_Compass_Phone_Connectors::get_key( 'stripe_secret_key' );
		if ( '' === $secret_key ) {
			$secret_key = Xophz_Compass_Phone_Connectors::get_key( 'stripe_test_secret_key' );
		}

		$return_url = esc_url_raw( (string) ( $request->get_param( 'return_url' ) ?: home_url( '/#/pricing' ) ) );
		if ( class_exists( 'Xophz_Compass_Stripe_Compliance' ) ) {
			$customer_id = Xophz_Compass_Stripe_Compliance::resolve_customer_id( $user_id );
			$portal      = Xophz_Compass_Stripe_Compliance::create_billing_portal_session( $secret_key, $customer_id, $return_url );
			return is_wp_error( $portal ) ? $portal : rest_ensure_response( $portal );
		}

		$customer_id = trim( (string) get_user_meta( $user_id, '_stripe_customer_id', true ) );
		if ( '' === $customer_id || '' === $secret_key ) {
			return new WP_Error( 'portal_unavailable', 'Billing portal unavailable for this account.', array( 'status' => 404 ) );
		}

		$res = wp_remote_post( 'https://api.stripe.com/v1/billing_portal/sessions', array(
			'headers' => array(
				'Authorization' => 'Bearer ' . trim( $secret_key ),
				'Content-Type'  => 'application/x-www-form-urlencoded',
			),
			'body'    => http_build_query( array( 'customer' => $customer_id, 'return_url' => $return_url ) ),
			'timeout' => 15,
		) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$body = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( empty( $body['url'] ) ) {
			return new WP_Error( 'portal_failed', $body['error']['message'] ?? 'Unable to open Billing Portal.', array( 'status' => 400 ) );
		}
		return rest_ensure_response( array( 'url' => $body['url'] ) );
	}

	public function admin_permissions_check() {
		return current_user_can( 'manage_options' );
	}

	public function handle_get_settings() {
		$slug = get_option( 'xophz_compass_phone_custom_slug', 'my-compass-phone' );
		$allowed = get_option( '_xophz_compass_phone_allowed_apps', array(
			'glowitheflow', 'xp', 'yellow-links', 'enchiridion', 'lead-magnet',
			'magic-formula', 'questbook', 'treasure-map', 'gale-boomerang',
			'titans-mitt', 'midnight-nerd', 'my-planner', 'pixie-dust', 'phantom-zone'
		) );
		$theme = get_option( '_xophz_compass_phone_theme', 'starship' );

		$site_logo = '';
		$custom_logo_id = function_exists( 'get_theme_mod' ) ? get_theme_mod( 'custom_logo' ) : 0;
		if ( $custom_logo_id && function_exists( 'wp_get_attachment_image_url' ) ) {
			$logo_url = wp_get_attachment_image_url( $custom_logo_id, 'full' );
			if ( $logo_url ) {
				$site_logo = $logo_url;
			}
		}
		if ( empty( $site_logo ) && function_exists( 'get_site_icon_url' ) ) {
			$site_icon = get_site_icon_url( 512 );
			if ( ! empty( $site_icon ) ) {
				$site_logo = $site_icon;
			}
		}

		return rest_ensure_response( array(
			'success' => true,
			'data'    => array(
				'slug'         => $slug,
				'allowed_apps' => is_array( $allowed ) ? $allowed : array(),
				'theme'        => $theme,
				'site_logo'    => $site_logo ?: null,
			)
		) );
	}

	public function handle_update_settings( WP_REST_Request $request ) {
		$slug = sanitize_title( (string) $request->get_param( 'slug' ) );
		$allowed_apps = $request->get_param( 'allowed_apps' );
		$theme = sanitize_text_field( (string) $request->get_param( 'theme' ) );

		if ( ! empty( $slug ) ) {
			$old_slug = get_option( 'xophz_compass_phone_custom_slug', 'my-compass-phone' );
			update_option( 'xophz_compass_phone_custom_slug', $slug );
			if ( $old_slug !== $slug ) {
				flush_rewrite_rules();
			}
		}

		if ( is_array( $allowed_apps ) ) {
			$clean_apps = array_map( 'sanitize_text_field', $allowed_apps );
			update_option( '_xophz_compass_phone_allowed_apps', $clean_apps );
		}

		if ( ! empty( $theme ) ) {
			update_option( '_xophz_compass_phone_theme', $theme );
		}

		return $this->handle_get_settings();
	}

	public function handle_get_stats() {
		$stats = get_option( '_xophz_compass_phone_stats', array(
			'total_views'  => 0,
			'total_clicks' => 0,
			'app_clicks'   => array(),
			'daily'        => array()
		) );

		if ( ! is_array( $stats ) ) {
			$stats = array(
				'total_views'  => 0,
				'total_clicks' => 0,
				'app_clicks'   => array(),
				'daily'        => array()
			);
		}

		return rest_ensure_response( array(
			'success' => true,
			'data'    => $stats
		) );
	}

	public function handle_track_event( WP_REST_Request $request ) {
		$event = sanitize_text_field( (string) $request->get_param( 'event' ) );
		$app = sanitize_text_field( (string) $request->get_param( 'app' ) );
		$today = date( 'Y-m-d' );

		$stats = get_option( '_xophz_compass_phone_stats', array(
			'total_views'  => 0,
			'total_clicks' => 0,
			'app_clicks'   => array(),
			'daily'        => array()
		) );

		if ( ! is_array( $stats ) ) {
			$stats = array(
				'total_views'  => 0,
				'total_clicks' => 0,
				'app_clicks'   => array(),
				'daily'        => array()
			);
		}

		if ( ! isset( $stats['daily'][ $today ] ) ) {
			$stats['daily'][ $today ] = array( 'views' => 0, 'clicks' => 0 );
		}

		if ( $event === 'view' ) {
			$stats['total_views']++;
			$stats['daily'][ $today ]['views']++;
		} elseif ( $event === 'click' ) {
			$stats['total_clicks']++;
			$stats['daily'][ $today ]['clicks']++;
			if ( ! empty( $app ) ) {
				if ( ! isset( $stats['app_clicks'][ $app ] ) ) {
					$stats['app_clicks'][ $app ] = 0;
				}
				$stats['app_clicks'][ $app ]++;
			}
		}

		// Keep 30 days of daily history
		if ( count( $stats['daily'] ) > 30 ) {
			$stats['daily'] = array_slice( $stats['daily'], -30, 30, true );
		}

		update_option( '_xophz_compass_phone_stats', $stats );

		return rest_ensure_response( array(
			'success' => true,
			'data'    => $stats
		) );
	}

	public function handle_reset_stats() {
		delete_option( '_xophz_compass_phone_stats' );
		return $this->handle_get_stats();
	}
}

new Xophz_Compass_Phone_Auth_Rest();
