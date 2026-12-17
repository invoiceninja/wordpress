<?php
/**
 * The Quote Request Form's fields, its signed configuration and validation.
 *
 * @package InvoiceNinja
 */

declare(strict_types=1);

namespace InvoiceNinja\Forms;

/**
 * Pure helpers (no database, no HTTP). The block's attributes become a small config that is
 * signed into the form's HTML, so a submission can only use the fields, products and
 * consent pages the admin chose, and cached pages keep working.
 */
final class FormConfig {

	/**
	 * Fields in display order, with whether each is shown and required by default.
	 */
	public const FIELDS = array(
		'first_name' => array( true, true ),
		'last_name'  => array( true, false ),
		'email'      => array( true, true ),
		'phone'      => array( true, false ),
		'product'    => array( true, false ),
		'quantity'   => array( false, false ),
		'needed_by'  => array( false, false ),
		'message'    => array( true, true ),
	);

	/**
	 * Largest quantity accepted.
	 */
	public const MAX_QUANTITY = 1000000;

	/**
	 * The product choice for "Not sure yet".
	 */
	public const NOT_SURE = 'not_sure';

	/**
	 * Types of the block's own questions, with the longest answer to each.
	 */
	public const QUESTION_TYPES = array(
		'text'     => 200,
		'number'   => 30,
		'textarea' => 2000,
		'select'   => 80,
	);

	/** Most questions a block can add, and most choices each can have. */
	public const MAX_QUESTIONS = 10;

	public const MAX_CHOICES = 20;

	/** Longest signed token read back: ten questions with twenty long choices each still fit. */
	private const MAX_TOKEN = 100000;

	/**
	 * Longest accepted value per field.
	 */
	public const MAX_LENGTH = array(
		'first_name' => 100,
		'last_name'  => 100,
		'email'      => 191,
		'phone'      => 40,
		'product'    => 64,
		'quantity'   => 12, // "1,000,000" or "1 000 000" with its separators.
		'needed_by'  => 10,
		'message'    => 5000,
	);

	/**
	 * The form's config from block attributes (camelCase: showPhone, requirePhone, showQuantity,
	 * showNeededBy, products, productMultiple, questions, privacyPage, requirePrivacy, termsPage, requireTerms).
	 *
	 * @param array<string, mixed> $attributes       Block or shortcode attributes.
	 * @param list<string>         $default_products Products offered when the block chooses none.
	 * @return array{fields: array<string, array{show: bool, required: bool}>, products: list<string>, multiple: bool, questions: list<array{label: string, type: string, required: bool, options: list<string>, field: int}>, privacy: array{page: int, required: bool}, terms: array{page: int, required: bool}}
	 */
	public static function fromAttributes( array $attributes, array $default_products = array() ): array {
		$fields = array();
		foreach ( self::FIELDS as $name => [ $show, $required ] ) {
			$key   = str_replace( ' ', '', ucwords( str_replace( '_', ' ', $name ) ) );
			$shown = 'email' === $name || self::bool( $attributes[ 'show' . $key ] ?? $show );
			// Email is how we reply, so it's always there and always required.
			$fields[ $name ] = array(
				'show'     => $shown,
				'required' => 'email' === $name || ( $shown && self::bool( $attributes[ 'require' . $key ] ?? $required ) ),
			);
		}
		$products = self::ids( $attributes['products'] ?? array() );
		if ( ! $products ) {
			$products = self::ids( $default_products );
		}
		if ( ! $products ) {
			// Nothing to choose from: no product field.
			$fields['product'] = array(
				'show'     => false,
				'required' => false,
			);
		}
		// The same defaults as block.json: privacy required, terms optional.
		$consent = static function ( string $which, bool $required ) use ( $attributes ): array {
			$page = max( 0, (int) ( $attributes[ $which . 'Page' ] ?? 0 ) );
			return array(
				'page'     => $page,
				'required' => $page > 0 && self::bool( $attributes[ 'require' . ucfirst( $which ) ] ?? $required ),
			);
		};
		return array(
			'fields'    => $fields,
			'products'  => $products,
			// Several products can be chosen (checkboxes) rather than one.
			'multiple'  => self::bool( $attributes['productMultiple'] ?? false ),
			'questions' => self::questions( $attributes['questions'] ?? array() ),
			'privacy'   => $consent( 'privacy', true ),
			'terms'     => $consent( 'terms', false ),
		);
	}

	/**
	 * The config with one more product, for a form opened by that product's Request quote
	 * button: offered even when the block doesn't list it or has no product question.
	 *
	 * @param array{fields: array<string, array{show: bool, required: bool}>, products: list<string>, multiple: bool, questions: list<array{label: string, type: string, required: bool, options: list<string>, field: int}>, privacy: array{page: int, required: bool}, terms: array{page: int, required: bool}} $config Config.
	 * @param string $product Product id.
	 * @return array{fields: array<string, array{show: bool, required: bool}>, products: list<string>, multiple: bool, questions: list<array{label: string, type: string, required: bool, options: list<string>, field: int}>, privacy: array{page: int, required: bool}, terms: array{page: int, required: bool}}
	 */
	public static function withProduct( array $config, string $product ): array {
		if ( ! $config['fields']['product']['show'] ) {
			// The block asks no product question: only this product, not the list it left out.
			$config['products']                  = array();
			$config['fields']['product']['show'] = true;
		}
		if ( ! in_array( $product, $config['products'], true ) ) {
			array_unshift( $config['products'], $product );
		}
		return $config;
	}

	/**
	 * The block's own questions, cleaned: ones without a label, and dropdowns without
	 * choices, are left out.
	 *
	 * @param mixed $value List of {label, type, required, options (one per line, or a list), field (Invoice Ninja quote custom field 1 to 4, 0 for none)}.
	 * @return list<array{label: string, type: string, required: bool, options: list<string>, field: int}>
	 */
	public static function questions( mixed $value ): array {
		$out  = array();
		$used = array();
		foreach ( is_array( $value ) ? $value : array() as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$label   = is_scalar( $row['label'] ?? '' ) ? mb_substr( sanitize_text_field( (string) ( $row['label'] ?? '' ) ), 0, 120 ) : '';
			$type    = is_string( $row['type'] ?? null ) && isset( self::QUESTION_TYPES[ $row['type'] ] ) ? $row['type'] : 'text';
			$lines   = $row['options'] ?? '';
			$lines   = is_array( $lines ) ? $lines : ( is_scalar( $lines ) ? explode( "\n", (string) $lines ) : array() );
			$options = array();
			foreach ( 'select' === $type ? $lines : array() as $line ) {
				$line = is_scalar( $line ) ? trim( mb_substr( sanitize_text_field( (string) $line ), 0, self::QUESTION_TYPES['select'] ) ) : '';
				if ( '' !== $line && ! in_array( $line, $options, true ) ) {
					$options[] = $line;
				}
			}
			if ( '' === $label || ( 'select' === $type && ! $options ) ) {
				continue;
			}
			$field = (int) ( is_scalar( $row['field'] ?? 0 ) ? $row['field'] ?? 0 : 0 );
			// Each custom field holds one answer: the first question to ask for it gets it.
			$field = $field >= 1 && $field <= 4 && ! isset( $used[ $field ] ) ? $field : 0;
			if ( $field > 0 ) {
				$used[ $field ] = true;
			}
			$out[] = array(
				'label'    => $label,
				'type'     => $type,
				'required' => self::bool( $row['required'] ?? false ),
				'options'  => array_slice( $options, 0, self::MAX_CHOICES ),
				'field'    => $field,
			);
		}
		return array_slice( $out, 0, self::MAX_QUESTIONS );
	}

	/**
	 * Check the answers to the block's own questions, sent as q1, q2 and so on.
	 *
	 * @param array<string, mixed> $config Config.
	 * @param array<string, mixed> $input  Submitted values.
	 * @return array{0: list<array{label: string, value: string, field: int}>, 1: array<string, string>} Answers given, and errors.
	 */
	private static function answers( array $config, array $input ): array {
		$answers = array();
		$errors  = array();
		foreach ( array_values( (array) ( $config['questions'] ?? array() ) ) as $i => $question ) {
			$name  = 'q' . ( $i + 1 );
			$type  = (string) $question['type'];
			$raw   = $input[ $name ] ?? '';
			$value = is_scalar( $raw ) ? trim( (string) $raw ) : '';
			$value = 'textarea' === $type ? sanitize_textarea_field( $value ) : sanitize_text_field( $value );
			$max   = self::QUESTION_TYPES[ $type ] ?? 200;
			if ( '' === $value ) {
				if ( ! empty( $question['required'] ) ) {
					/* translators: %s: the question */
					$errors[ $name ] = sprintf( __( 'Please answer: %s', 'invoiceninja' ), $question['label'] );
				}
				continue;
			}
			if ( mb_strlen( $value ) > $max ) {
				/* translators: %d: maximum number of characters */
				$errors[ $name ] = sprintf( __( 'Use %d characters or fewer.', 'invoiceninja' ), $max );
			} elseif ( 'number' === $type && ! preg_match( '/^-?\d[\d\s.,\x{00A0}\x{202F}\']*$/u', $value ) ) {
				$errors[ $name ] = __( 'Enter a number.', 'invoiceninja' );
			} elseif ( 'select' === $type && ! in_array( $value, (array) $question['options'], true ) ) {
				$errors[ $name ] = __( 'Choose one of the listed options.', 'invoiceninja' );
			} else {
				$answers[] = array(
					// The admin's own words as plain text: cleaning turned "< 10 seats" into "&lt; 10 seats".
					'label' => wp_specialchars_decode( (string) $question['label'] ),
					'value' => 'select' === $type ? wp_specialchars_decode( $value ) : $value,
					'field' => (int) $question['field'],
				);
			}
		}
		return array( $answers, $errors );
	}

	/**
	 * A list of product ids from an array or a comma-separated string.
	 *
	 * @param mixed $value Value.
	 * @return list<string>
	 */
	public static function ids( mixed $value ): array {
		$list = is_array( $value ) ? $value : explode( ',', (string) $value );
		$out  = array();
		foreach ( $list as $id ) {
			$id = is_scalar( $id ) ? trim( (string) $id ) : '';
			if ( '' !== $id && preg_match( '/^[A-Za-z0-9]{1,64}$/', $id ) && ! in_array( $id, $out, true ) ) {
				$out[] = $id;
			}
		}
		return array_slice( $out, 0, 100 );
	}

	/**
	 * A redirect address: a full http(s) URL, or '' when it isn't one.
	 *
	 * @param string $url URL.
	 */
	public static function redirectUrl( string $url ): string {
		$url    = trim( $url );
		$scheme = strtolower( (string) wp_parse_url( $url, PHP_URL_SCHEME ) );
		if ( '' === $url || ! in_array( $scheme, array( 'http', 'https' ), true ) || false === filter_var( $url, FILTER_VALIDATE_URL ) ) {
			return '';
		}
		return esc_url_raw( $url, array( 'http', 'https' ) );
	}

	/**
	 * Sign a config together with the time the form was rendered.
	 *
	 * @param array<string, mixed> $config Config.
	 * @param int                  $time   Render time.
	 * @param string               $secret Signing secret.
	 */
	public static function sign( array $config, int $time, #[\SensitiveParameter] string $secret ): string {
		$data = self::base64( (string) wp_json_encode( array( $config, $time ), JSON_UNESCAPED_UNICODE ) );
		return $data . '.' . hash_hmac( 'sha256', 'quote_form|' . $data, $secret );
	}

	/**
	 * Read a signed form token.
	 *
	 * @param string $token  Token.
	 * @param string $secret Signing secret.
	 * @return array{config: array<string, mixed>, time: int}|null Null when forged or damaged.
	 */
	public static function verify( string $token, #[\SensitiveParameter] string $secret ): ?array {
		$parts = explode( '.', $token );
		if ( 2 !== count( $parts ) || strlen( $token ) > self::MAX_TOKEN ) {
			return null;
		}
		[ $data, $mac ] = $parts;
		if ( ! hash_equals( hash_hmac( 'sha256', 'quote_form|' . $data, $secret ), $mac ) ) {
			return null;
		}
		$decoded = json_decode( (string) base64_decode( strtr( $data, '-_', '+/' ), true ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- signed form token.
		if ( ! is_array( $decoded ) || ! isset( $decoded[0], $decoded[1] ) || ! is_array( $decoded[0] ) ) {
			return null;
		}
		return array(
			'config' => $decoded[0],
			'time'   => (int) $decoded[1],
		);
	}

	/**
	 * Check a submission against the config.
	 *
	 * @param array<string, mixed> $config Config from fromAttributes().
	 * @param array<string, mixed> $input  Submitted values.
	 * @param int|null             $now    Now (for tests).
	 * @return array{values: array<string, string>, answers: list<array{label: string, value: string, field: int}>, consents: array<string, bool>, errors: array<string, string>}
	 */
	public static function validate( array $config, array $input, ?int $now = null ): array {
		$now    = $now ?? time();
		$values = array();
		$errors = array();
		foreach ( self::FIELDS as $name => $unused ) {
			unset( $unused );
			$field = (array) ( $config['fields'][ $name ] ?? array() );
			$raw   = $input[ $name ] ?? '';
			if ( 'product' === $name ) {
				$values[ $name ] = '';
				if ( ! empty( $field['show'] ) ) {
					[ $chosen, $error ] = self::products( $config, $raw, ! empty( $field['required'] ) );
					$values[ $name ]    = implode( ',', $chosen );
					if ( '' !== $error ) {
						$errors[ $name ] = $error;
					}
				}
				continue;
			}
			$value = is_scalar( $raw ) ? trim( (string) $raw ) : '';
			$value = 'message' === $name ? sanitize_textarea_field( $value ) : sanitize_text_field( $value );
			if ( empty( $field['show'] ) ) {
				$values[ $name ] = '';
				continue;
			}
			if ( mb_strlen( $value ) > self::MAX_LENGTH[ $name ] ) {
				/* translators: %d: maximum number of characters */
				$errors[ $name ] = sprintf( __( 'Use %d characters or fewer.', 'invoiceninja' ), self::MAX_LENGTH[ $name ] );
			} elseif ( '' === $value && ! empty( $field['required'] ) ) {
				$errors[ $name ] = self::requiredMessage( $name );
			} elseif ( 'email' === $name && ! is_email( $value ) ) {
				$errors[ $name ] = __( 'Enter an email address like name@example.com.', 'invoiceninja' );
			} elseif ( 'phone' === $name && '' !== $value && ! preg_match( '/^[0-9+().\/\s-]{3,40}$/', $value ) ) {
				$errors[ $name ] = __( 'Enter a phone number using digits, spaces and + ( ) - only.', 'invoiceninja' );
			} elseif ( 'quantity' === $name && '' !== $value && null === self::quantity( $value ) ) {
				/* translators: %s: largest number allowed */
				$errors[ $name ] = sprintf( __( 'Enter a whole number from 1 to %s.', 'invoiceninja' ), number_format_i18n( self::MAX_QUANTITY ) );
			} elseif ( 'needed_by' === $name && '' !== $value && ! self::neededBy( $value, $now ) ) {
				$errors[ $name ] = __( "Choose a date that hasn't passed, within the next five years.", 'invoiceninja' );
			}
			if ( 'quantity' === $name && null !== self::quantity( $value ) ) {
				$value = (string) self::quantity( $value );
			}
			$values[ $name ] = 'email' === $name ? strtolower( $value ) : $value;
		}
		[ $answers, $wrong ] = self::answers( $config, $input );
		if ( isset( $errors['message'] ) ) {
			// In the form's order: the questions come just before the message.
			$wrong['message'] = $errors['message'];
			unset( $errors['message'] );
		}
		$errors  += $wrong;
		$consents = array();
		foreach ( array( 'privacy', 'terms' ) as $which ) {
			$page = (int) ( $config[ $which ]['page'] ?? 0 );
			if ( $page <= 0 ) {
				continue;
			}
			$consents[ $which ] = self::bool( $input[ $which ] ?? false );
			if ( ! $consents[ $which ] && ! empty( $config[ $which ]['required'] ) ) {
				$errors[ $which ] = 'privacy' === $which
					? __( 'Please agree to the privacy policy to send your request.', 'invoiceninja' )
					: __( 'Please agree to the terms to send your request.', 'invoiceninja' );
			}
		}
		return array(
			'values'   => $values,
			'answers'  => $answers,
			'consents' => $consents,
			'errors'   => $errors,
		);
	}

	/**
	 * The products chosen: one answer, or with "multiple" any number of them, each one of
	 * the form's products or "Not sure yet", which only counts on its own.
	 *
	 * @param array<string, mixed> $config   Config.
	 * @param mixed                $raw      Submitted value: a string, or a list of them.
	 * @param bool                 $required Whether an answer is needed.
	 * @return array{0: list<string>, 1: string} The chosen ids and an error, or ''.
	 */
	private static function products( array $config, mixed $raw, bool $required ): array {
		$multiple = ! empty( $config['multiple'] );
		$list     = is_array( $raw ) ? array_values( $raw ) : array( $raw );
		$allowed  = array_map( 'strval', (array) ( $config['products'] ?? array() ) );
		$chosen   = array();
		$invalid  = ! $multiple && count( $list ) > 1;
		foreach ( $list as $one ) {
			$one = is_scalar( $one ) ? trim( sanitize_text_field( (string) $one ) ) : '';
			if ( '' === $one ) {
				continue;
			}
			if ( self::NOT_SURE !== $one && ! in_array( $one, $allowed, true ) ) {
				$invalid = true;
			} elseif ( ! in_array( $one, $chosen, true ) ) {
				$chosen[] = $one;
			}
		}
		if ( $invalid ) {
			return array( array(), $multiple ? __( 'Choose from the listed options.', 'invoiceninja' ) : __( 'Choose one of the listed options.', 'invoiceninja' ) );
		}
		if ( count( $chosen ) > 1 ) {
			$chosen = array_values( array_diff( $chosen, array( self::NOT_SURE ) ) );
		}
		if ( ! $chosen && $required ) {
			return array( array(), self::requiredMessage( 'product' ) );
		}
		return array( $chosen, '' );
	}

	/**
	 * The product ids in a lead's product value ("a,b", or one id from before forms took several).
	 *
	 * @param string $value Value.
	 * @return list<string>
	 */
	public static function chosen( string $value ): array {
		return array_values( array_filter( array_map( 'trim', explode( ',', $value ) ), static fn( string $id ): bool => '' !== $id ) );
	}

	/**
	 * The answers to the block's own questions saved with a lead.
	 *
	 * @param array<string, mixed> $fields Lead fields.
	 * @return list<array{label: string, value: string, field: int}>
	 */
	public static function savedAnswers( array $fields ): array {
		$out = array();
		foreach ( is_array( $fields['answers'] ?? null ) ? $fields['answers'] : array() as $answer ) {
			if ( is_array( $answer ) && '' !== (string) ( $answer['value'] ?? '' ) ) {
				$out[] = array(
					'label' => (string) ( $answer['label'] ?? '' ),
					'value' => (string) $answer['value'],
					'field' => (int) ( $answer['field'] ?? 0 ),
				);
			}
		}
		return $out;
	}

	/**
	 * The label of each field.
	 *
	 * @return array<string, string>
	 */
	public static function labels(): array {
		return array(
			'first_name' => __( 'First name', 'invoiceninja' ),
			'last_name'  => __( 'Last name', 'invoiceninja' ),
			'email'      => __( 'Email', 'invoiceninja' ),
			'phone'      => __( 'Phone', 'invoiceninja' ),
			'product'    => __( 'What are you interested in?', 'invoiceninja' ),
			'quantity'   => __( 'Quantity', 'invoiceninja' ),
			'needed_by'  => __( 'Needed by', 'invoiceninja' ),
			'message'    => __( 'Message', 'invoiceninja' ),
		);
	}

	/**
	 * "Enter your first name." and so on.
	 *
	 * @param string $name Field.
	 */
	private static function requiredMessage( string $name ): string {
		return match ( $name ) {
			'first_name' => __( 'Enter your first name.', 'invoiceninja' ),
			'last_name'  => __( 'Enter your last name.', 'invoiceninja' ),
			'email'      => __( 'Enter your email address.', 'invoiceninja' ),
			'phone'      => __( 'Enter your phone number.', 'invoiceninja' ),
			'product'    => __( 'Choose what you are interested in.', 'invoiceninja' ),
			'quantity'   => __( 'Enter how many you need.', 'invoiceninja' ),
			'needed_by'  => __( 'Enter the date you need it by.', 'invoiceninja' ),
			default      => __( 'Tell us what you need.', 'invoiceninja' ),
		};
	}

	/**
	 * A requested quantity as a whole number (1 to MAX_QUANTITY), or null when it isn't one.
	 * Thousands separators are allowed ("1,200", "1 200"); decimals are not.
	 *
	 * @param string $value Value.
	 */
	public static function quantity( string $value ): ?int {
		$digits = (string) preg_replace( '/[\s,.\x{00A0}\x{202F}\']/u', '', trim( $value ) );
		if ( ! preg_match( '/^[0-9]{1,7}$/', $digits ) || preg_match( '/[.,]\d{1,2}$/', trim( $value ) ) ) {
			return null;
		}
		$number = (int) $digits;
		return $number >= 1 && $number <= self::MAX_QUANTITY ? $number : null;
	}

	/**
	 * Whether a "needed by" date is a real YYYY-MM-DD date from yesterday (time zones) to five
	 * years ahead.
	 *
	 * @param string $value Value.
	 * @param int    $now   Now.
	 */
	public static function neededBy( string $value, int $now ): bool {
		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m ) || ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
			return false;
		}
		return $value >= gmdate( 'Y-m-d', $now - DAY_IN_SECONDS ) && $value <= gmdate( 'Y-m-d', $now + 5 * 366 * DAY_IN_SECONDS );
	}

	/**
	 * A loose boolean (true, "true", "1", "on").
	 *
	 * @param mixed $value Value.
	 */
	private static function bool( mixed $value ): bool {
		return is_bool( $value ) ? $value : (bool) filter_var( $value, FILTER_VALIDATE_BOOLEAN );
	}

	/**
	 * URL-safe base64 without padding.
	 *
	 * @param string $raw Raw bytes.
	 */
	private static function base64( string $raw ): string {
		return rtrim( strtr( base64_encode( $raw ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- signed form token.
	}
}
