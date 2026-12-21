<?php
/**
 * The co-pilot's connection to the AI companies: Claude (Anthropic), ChatGPT (OpenAI) and Gemini (Google).
 *
 * Every call goes from Quest's server with wp_remote_post, so keys never reach the browser.
 * One loop runs the read-only Quest tools the model asks for (search creators, quests, services),
 * then returns the final text and the tokens used.
 *
 * Plain HTTP rather than the companies' PHP SDKs: the plugin ships without Composer, and the
 * same code path has to cover three providers.
 */

defined( 'ABSPATH' ) || exit;

class Quest_Copilot_AI {

	const ANTHROPIC_VERSION = '2026-10-21';
	const TIMEOUT           = 60;
	const MAX_ROUNDS        = 4; // tool calls before the model must answer
	const MAX_TOKENS        = 4000;

	/** Claude models that take the server-side refusal fallback (skill rule: on by default). */
	const FALLBACK_MODELS = array( 'claude-opus-5-5', 'claude-sonnet-5-5', 'claude-opus-5', 'claude-fable-5-2', 'claude-fable-5-1' );

	public static function providers(): array {
		// Gemini first: Google's free tier (AI Studio key, no billing) is the way to use the co-pilot for free.
		return array(
			'gemini'    => array(
				'label'   => __( 'Gemini (Google): free tier', 'quest-core' ),
				'default' => 'gemini-3.8-flash',
				'keys'    => 'https://aistudio.google.com/apikey',
				'hint'    => __( 'Free from Google AI Studio, within Google’s daily limits', 'quest-core' ),
				'free'    => true,
			),
			'anthropic' => array(
				'label'   => __( 'Claude (Anthropic): paid per use', 'quest-core' ),
				'default' => 'claude-opus-5-5',
				'keys'    => 'https://platform.claude.com/settings/keys',
				'hint'    => __( 'Starts with sk-ant-. You add prepaid credit at Anthropic.', 'quest-core' ),
				'free'    => false,
			),
			'openai'    => array(
				'label'   => __( 'ChatGPT (OpenAI): paid per use', 'quest-core' ),
				'default' => '',
				'keys'    => 'https://platform.openai.com/api-keys',
				'hint'    => __( 'Starts with sk-. You add prepaid credit at OpenAI.', 'quest-core' ),
				'free'    => false,
			),
		);
	}

	/** Short name for messages ("Gemini", "Claude", "ChatGPT"). */
	public static function short( string $provider ): string {
		return array( 'gemini' => 'Gemini', 'anthropic' => 'Claude', 'openai' => 'ChatGPT' )[ $provider ] ?? $provider;
	}

	/* ---------- Keys at rest ---------- */

	private static function secret(): string {
		return sodium_crypto_generichash( wp_salt( 'auth' ) . '|quest-copilot', '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES );
	}

	public static function can_encrypt(): bool {
		return function_exists( 'sodium_crypto_secretbox' );
	}

	public static function encrypt( string $plain ): string {
		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		return base64_encode( $nonce . sodium_crypto_secretbox( $plain, $nonce, self::secret() ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
	}

	public static function decrypt( string $stored ): string {
		if ( '' === $stored || ! self::can_encrypt() ) {
			return '';
		}
		$raw = base64_decode( $stored, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return '';
		}
		$out = sodium_crypto_secretbox_open( substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), self::secret() );
		return false === $out ? '' : $out;
	}

	/* ---------- Models ---------- */

	/**
	 * Models the key can use, newest first, for the picker.
	 *
	 * @return array<string,string>|WP_Error id => label
	 */
	public static function models( string $provider, string $key ) {
		switch ( $provider ) {
			case 'anthropic':
				$res = self::get( 'https://api.anthropic.com/v1/models?limit=100', array( 'x-api-key' => $key, 'anthropic-version' => self::ANTHROPIC_VERSION ) );
				if ( is_wp_error( $res ) ) {
					return $res;
				}
				$out = array();
				foreach ( (array) ( $res['data'] ?? array() ) as $m ) {
					$out[ (string) $m['id'] ] = (string) ( $m['display_name'] ?? $m['id'] );
				}
				return $out;
			case 'openai':
				$res = self::get( 'https://api.openai.com/v1/models', array( 'Authorization' => 'Bearer ' . $key ) );
				if ( is_wp_error( $res ) ) {
					return $res;
				}
				$rows = array_filter( (array) ( $res['data'] ?? array() ), fn( $m ) => preg_match( '/^(gpt|o\d|chatgpt)/', (string) ( $m['id'] ?? '' ) ) && ! preg_match( '/(audio|realtime|image|tts|transcribe|search|embedding|moderation)/', (string) $m['id'] ) );
				usort( $rows, fn( $a, $b ) => ( $b['created'] ?? 0 ) <=> ( $a['created'] ?? 0 ) );
				$out = array();
				foreach ( $rows as $m ) {
					$out[ (string) $m['id'] ] = (string) $m['id'];
				}
				return $out;
			case 'gemini':
				$res = self::get( 'https://generativelanguage.googleapis.com/v1beta/models?pageSize=200', array( 'x-goog-api-key' => $key ) );
				if ( is_wp_error( $res ) ) {
					return $res;
				}
				$out = array();
				foreach ( (array) ( $res['models'] ?? array() ) as $m ) {
					if ( ! in_array( 'generateContent', (array) ( $m['supportedGenerationMethods'] ?? array() ), true ) || ! str_contains( (string) $m['name'], 'gemini' ) ) {
						continue;
					}
					$out[ preg_replace( '#^models/#', '', (string) $m['name'] ) ] = (string) ( $m['displayName'] ?? $m['name'] );
				}
				uksort( $out, fn( $a, $b ) => array( ! str_contains( $b, 'flash' ), $b ) <=> array( ! str_contains( $a, 'flash' ), $a ) ); // Flash models (free tier) first, newest names first
				return $out;
		}
		return new WP_Error( 'quest_ai', __( 'Unknown AI company.', 'quest-core' ) );
	}

	/* ---------- Chat ---------- */

	/**
	 * Run one co-pilot turn.
	 *
	 * @param array    $history [{role: user|assistant, text}], oldest first, ending with the user's message
	 * @param array    $tools   [{name, description, schema}]
	 * @param callable $run     fn(string $name, array $input): string — runs a tool, returns JSON text
	 * @return array{text:string, in:int, out:int}|WP_Error
	 */
	public static function chat( string $provider, string $key, string $model, string $system, array $history, array $tools, callable $run ) {
		switch ( $provider ) {
			case 'anthropic':
				return self::chat_anthropic( $key, $model, $system, $history, $tools, $run );
			case 'openai':
				return self::chat_openai( $key, $model, $system, $history, $tools, $run );
			case 'gemini':
				return self::chat_gemini( $key, $model, $system, $history, $tools, $run );
		}
		return new WP_Error( 'quest_ai', __( 'Unknown AI company.', 'quest-core' ) );
	}

	private static function chat_anthropic( string $key, string $model, string $system, array $history, array $tools, callable $run ) {
		$messages = array_map( fn( $m ) => array( 'role' => $m['role'], 'content' => $m['text'] ), $history );
		$headers  = array( 'x-api-key' => $key, 'anthropic-version' => self::ANTHROPIC_VERSION );
		$body     = array(
			'model'         => $model,
			'max_tokens'    => self::MAX_TOKENS,
			'system'        => $system,
			'output_config' => array( 'effort' => 'medium' ),
			'tools'         => array_map( fn( $t ) => array( 'name' => $t['name'], 'description' => $t['description'], 'input_schema' => $t['schema'] ), $tools ),
		);
		if ( in_array( $model, self::FALLBACK_MODELS, true ) ) {
			$headers['anthropic-beta'] = 'server-side-fallback-2026-07-01';
			$body['fallbacks']         = 'default';
		}
		$in  = 0;
		$out = 0;
		for ( $round = 0; $round <= self::MAX_ROUNDS; $round++ ) {
			$body['messages'] = $messages;
			if ( self::MAX_ROUNDS === $round ) {
				$body['tool_choice'] = array( 'type' => 'none' ); // last round: answer with what it has
			}
			$res = self::post( 'https://api.anthropic.com/v1/messages', $headers, $body );
			if ( is_wp_error( $res ) ) {
				return $res;
			}
			$in  += (int) ( $res['usage']['input_tokens'] ?? 0 ) + (int) ( $res['usage']['cache_read_input_tokens'] ?? 0 ) + (int) ( $res['usage']['cache_creation_input_tokens'] ?? 0 );
			$out += (int) ( $res['usage']['output_tokens'] ?? 0 );
			$stop = (string) ( $res['stop_reason'] ?? '' );
			if ( 'refusal' === $stop ) {
				return array( 'text' => __( "Sorry, I can't help with that one.", 'quest-core' ), 'in' => $in, 'out' => $out );
			}
			$content = (array) ( $res['content'] ?? array() );
			if ( 'tool_use' !== $stop ) {
				$text = implode( "\n\n", array_map( fn( $b ) => (string) $b['text'], array_filter( $content, fn( $b ) => 'text' === ( $b['type'] ?? '' ) ) ) );
				return array( 'text' => trim( $text ), 'in' => $in, 'out' => $out );
			}
			$messages[] = array( 'role' => 'assistant', 'content' => $content ); // unchanged, thinking blocks included
			$results    = array();
			foreach ( $content as $b ) {
				if ( 'tool_use' === ( $b['type'] ?? '' ) ) {
					$results[] = array( 'type' => 'tool_result', 'tool_use_id' => $b['id'], 'content' => $run( (string) $b['name'], (array) $b['input'] ) );
				}
			}
			$messages[] = array( 'role' => 'user', 'content' => $results ); // all results in one message
		}
		return new WP_Error( 'quest_ai', __( 'The AI took too many steps. Try asking in a simpler way.', 'quest-core' ) );
	}

	private static function chat_openai( string $key, string $model, string $system, array $history, array $tools, callable $run ) {
		$input = array_map( fn( $m ) => array( 'role' => $m['role'], 'content' => $m['text'] ), $history );
		$body  = array(
			'model'        => $model,
			'instructions' => $system,
			'store'        => false,
			'include'      => array( 'reasoning.encrypted_content' ), // reasoning can be sent back without storage
			'tools'        => array_map( fn( $t ) => array( 'type' => 'function', 'name' => $t['name'], 'description' => $t['description'], 'parameters' => $t['schema'] ), $tools ),
		);
		$headers = array( 'Authorization' => 'Bearer ' . $key );
		$in      = 0;
		$out     = 0;
		for ( $round = 0; $round <= self::MAX_ROUNDS; $round++ ) {
			$body['input'] = $input;
			if ( self::MAX_ROUNDS === $round ) {
				$body['tool_choice'] = 'none';
			}
			$res = self::post( 'https://api.openai.com/v1/responses', $headers, $body );
			if ( is_wp_error( $res ) ) {
				return $res;
			}
			$in  += (int) ( $res['usage']['input_tokens'] ?? 0 );
			$out += (int) ( $res['usage']['output_tokens'] ?? 0 );
			$calls = array();
			$text  = '';
			foreach ( (array) ( $res['output'] ?? array() ) as $item ) {
				if ( 'function_call' === ( $item['type'] ?? '' ) ) {
					$calls[] = $item;
				} elseif ( 'message' === ( $item['type'] ?? '' ) ) {
					foreach ( (array) ( $item['content'] ?? array() ) as $c ) {
						if ( 'output_text' === ( $c['type'] ?? '' ) ) {
							$text .= (string) $c['text'];
						}
					}
				}
			}
			if ( ! $calls ) {
				return array( 'text' => trim( $text ), 'in' => $in, 'out' => $out );
			}
			foreach ( (array) $res['output'] as $item ) {
				$input[] = $item; // reasoning + calls go back as they came
			}
			foreach ( $calls as $c ) {
				$args    = json_decode( (string) ( $c['arguments'] ?? '' ), true );
				$input[] = array( 'type' => 'function_call_output', 'call_id' => $c['call_id'], 'output' => $run( (string) $c['name'], is_array( $args ) ? $args : array() ) );
			}
		}
		return new WP_Error( 'quest_ai', __( 'The AI took too many steps. Try asking in a simpler way.', 'quest-core' ) );
	}

	private static function chat_gemini( string $key, string $model, string $system, array $history, array $tools, callable $run ) {
		$contents = array_map( fn( $m ) => array( 'role' => 'assistant' === $m['role'] ? 'model' : 'user', 'parts' => array( array( 'text' => $m['text'] ) ) ), $history );
		$decls    = array_map( fn( $t ) => array( 'name' => $t['name'], 'description' => $t['description'], 'parameters' => $t['schema'] ), $tools );
		$url      = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode( $model ) . ':generateContent';
		$headers  = array( 'x-goog-api-key' => $key );
		$in       = 0;
		$out      = 0;
		for ( $round = 0; $round <= self::MAX_ROUNDS; $round++ ) {
			$body = array(
				'systemInstruction' => array( 'parts' => array( array( 'text' => $system ) ) ),
				'contents'          => $contents,
				'tools'             => array( array( 'functionDeclarations' => $decls ) ),
			);
			if ( self::MAX_ROUNDS === $round ) {
				$body['toolConfig'] = array( 'functionCallingConfig' => array( 'mode' => 'NONE' ) );
			}
			$res = self::post( $url, $headers, $body );
			if ( is_wp_error( $res ) ) {
				return 'quest_ai_limit' === $res->get_error_code() ? new WP_Error( 'quest_ai_limit', __( 'You’ve reached your free Gemini limit for now. Wait a minute and try again. If it keeps happening, the daily limit is used up and it comes back tomorrow, or you can add a paid key.', 'quest-core' ) ) : $res;
			}
			$in  += (int) ( $res['usageMetadata']['promptTokenCount'] ?? 0 );
			$out += (int) ( $res['usageMetadata']['candidatesTokenCount'] ?? 0 ) + (int) ( $res['usageMetadata']['thoughtsTokenCount'] ?? 0 );
			$content = $res['candidates'][0]['content'] ?? null;
			if ( ! is_array( $content ) ) {
				return array( 'text' => __( "Sorry, I can't help with that one.", 'quest-core' ), 'in' => $in, 'out' => $out );
			}
			$calls = array();
			$text  = '';
			foreach ( (array) ( $content['parts'] ?? array() ) as $p ) {
				if ( isset( $p['functionCall'] ) ) {
					$calls[] = $p['functionCall'];
				} elseif ( isset( $p['text'] ) && empty( $p['thought'] ) ) {
					$text .= (string) $p['text'];
				}
			}
			if ( ! $calls ) {
				return array( 'text' => trim( $text ), 'in' => $in, 'out' => $out );
			}
			$contents[] = $content; // thought signatures stay attached
			$parts      = array();
			foreach ( $calls as $c ) {
				$parts[] = array( 'functionResponse' => array( 'name' => (string) $c['name'], 'response' => array( 'result' => json_decode( $run( (string) $c['name'], (array) ( $c['args'] ?? array() ) ), true ) ) ) );
			}
			$contents[] = array( 'role' => 'user', 'parts' => $parts );
		}
		return new WP_Error( 'quest_ai', __( 'The AI took too many steps. Try asking in a simpler way.', 'quest-core' ) );
	}

	/* ---------- HTTP ---------- */

	private static function post( string $url, array $headers, array $body ) {
		$res = wp_remote_post( $url, array(
			'timeout' => self::TIMEOUT,
			'headers' => $headers + array( 'Content-Type' => 'application/json' ),
			'body'    => wp_json_encode( $body ),
		) );
		return self::decode( $res );
	}

	private static function get( string $url, array $headers ) {
		return self::decode( wp_remote_get( $url, array( 'timeout' => 20, 'headers' => $headers ) ) );
	}

	/** JSON body, or a WP_Error with a message a member can act on. */
	private static function decode( $res ) {
		if ( is_wp_error( $res ) ) {
			return new WP_Error( 'quest_ai', __( "Couldn't reach the AI. Check your connection and try again.", 'quest-core' ) );
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$json = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( $code >= 200 && $code < 300 && is_array( $json ) ) {
			return $json;
		}
		if ( 401 === $code || 403 === $code ) {
			return new WP_Error( 'quest_ai_key', __( 'The AI company refused the key. Check that it is correct and still active.', 'quest-core' ) );
		}
		if ( 429 === $code ) {
			return new WP_Error( 'quest_ai_limit', __( 'The AI is busy, or this key has reached its limit or run out of credit. Try again in a minute.', 'quest-core' ) );
		}
		if ( 404 === $code ) {
			return new WP_Error( 'quest_ai', __( 'That AI model is not available on this key. Pick another model.', 'quest-core' ) );
		}
		$msg = is_array( $json ) ? (string) ( $json['error']['message'] ?? '' ) : '';
		/* translators: %s: error text from the AI company */
		return new WP_Error( 'quest_ai', $msg ? sprintf( __( 'The AI returned an error: %s', 'quest-core' ), mb_substr( $msg, 0, 200 ) ) : __( 'The AI returned an error. Try again.', 'quest-core' ) );
	}
}
