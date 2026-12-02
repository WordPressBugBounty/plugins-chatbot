<?php
/**
 * Email checks for chat leads (lead capture plan, "Email verification", layers 1 and 2).
 *
 * Layer 1 (format, typo hint, obvious fakes) also runs in the browser; the server repeats it.
 * Layer 2 adds a DNS check that the domain can receive mail (MX, else A; cached 7 days per domain),
 * the bundled list of disposable domains (data/disposable-domains.txt) and role addresses (info@…).
 * Mail servers are never probed: hosts block the port, and it puts the site's IP on blocklists.
 *
 * Statuses: valid (passed), risky (disposable or role: kept, never emailed by AI Marketing unless the
 * admin chooses), invalid (not saved as a lead; the visitor is asked again, once). "verified" is set
 * later, when the visitor types a code (Visitor\Verification).
 *
 * @package wpbot-chatbot
 */

namespace QuantumCloud\Chatbot\Leads;

defined( 'ABSPATH' ) || exit;

/**
 * Email checks.
 */
final class Email_Check {

	const VALID    = 'valid';
	const RISKY    = 'risky';
	const INVALID  = 'invalid';
	const VERIFIED = 'verified';

	/**
	 * Common domain typos and their fix.
	 *
	 * @var array<string,string>
	 */
	const TYPOS = array(
		'gmial.com'      => 'gmail.com',
		'gmai.com'       => 'gmail.com',
		'gmal.com'       => 'gmail.com',
		'gmaill.com'     => 'gmail.com',
		'gamil.com'      => 'gmail.com',
		'gnail.com'      => 'gmail.com',
		'gmail.co'       => 'gmail.com',
		'gmail.con'      => 'gmail.com',
		'gmail.cm'       => 'gmail.com',
		'gmail.om'       => 'gmail.com',
		'googlemail.con' => 'googlemail.com',
		'hotmial.com'    => 'hotmail.com',
		'hotmal.com'     => 'hotmail.com',
		'hotmai.com'     => 'hotmail.com',
		'hotmail.con'    => 'hotmail.com',
		'hotmail.co'     => 'hotmail.com',
		'homail.com'     => 'hotmail.com',
		'yaho.com'       => 'yahoo.com',
		'yahooo.com'     => 'yahoo.com',
		'yhoo.com'       => 'yahoo.com',
		'yahoo.con'      => 'yahoo.com',
		'yahoo.co'       => 'yahoo.com',
		'outlok.com'     => 'outlook.com',
		'outllok.com'    => 'outlook.com',
		'outlook.con'    => 'outlook.com',
		'iclod.com'      => 'icloud.com',
		'icloud.con'     => 'icloud.com',
		'icoud.com'      => 'icloud.com',
		'aol.con'        => 'aol.com',
		'live.con'       => 'live.com',
		'protonmail.con' => 'protonmail.com',
	);

	/**
	 * Local parts of role addresses (accepted, tagged risky).
	 *
	 * @var string[]
	 */
	const ROLES = array( 'info', 'sales', 'admin', 'administrator', 'support', 'contact', 'hello', 'office', 'noreply', 'no-reply', 'webmaster', 'billing', 'marketing', 'help', 'enquiries', 'inquiries', 'team', 'mail', 'postmaster', 'abuse' );

	/**
	 * Domains that never receive real mail.
	 *
	 * @var string[]
	 */
	const FAKE_DOMAINS = array( 'example.com', 'example.org', 'example.net', 'test.com', 'test.test', 'email.com.invalid', 'domain.com', 'mail.test', 'fake.com', 'noemail.com', 'none.com', 'nomail.com', 'asdf.com', 'qwerty.com', 'localhost' );

	/**
	 * Check an address: format, typo, fakes, then (when $dns) mail server, disposable list and role.
	 *
	 * @param string $email Address as typed.
	 * @param bool   $dns   Whether to run layer 2 (DNS, disposable list, role).
	 * @return array{status:string,reason:string,suggestion:string,email:string}
	 */
	public static function check( $email, $dns = true ) {
		$email  = strtolower( trim( (string) $email ) );
		$result = array(
			'status'     => self::VALID,
			'reason'     => '',
			'suggestion' => '',
			'email'      => $email,
		);
		if ( ! self::is_format_ok( $email ) ) {
			$result['status'] = self::INVALID;
			$result['reason'] = 'format';
			return $result;
		}
		$result['suggestion'] = self::suggest( $email );
		if ( self::is_fake( $email ) ) {
			$result['status'] = self::INVALID;
			$result['reason'] = 'fake';
			return $result;
		}
		if ( ! $dns ) {
			return $result;
		}
		list( $local, $domain ) = explode( '@', $email, 2 );
		if ( self::is_disposable( $domain ) ) {
			$result['status'] = self::RISKY;
			$result['reason'] = 'disposable';
			return $result;
		}
		if ( ! self::domain_receives_mail( $domain ) ) {
			$result['status'] = self::INVALID;
			$result['reason'] = 'no_mail_server';
			return $result;
		}
		if ( in_array( $local, self::ROLES, true ) ) {
			$result['status'] = self::RISKY;
			$result['reason'] = 'role';
		}
		// Layer 4: the email checking service, when set up (Professional and Master).
		$service = Email_Checker::check( $email );
		if ( self::INVALID === $service['status'] || ( self::RISKY === $service['status'] && self::VALID === $result['status'] ) ) {
			$result['status'] = $service['status'];
			$result['reason'] = $service['reason'];
		}
		return $result;
	}

	/**
	 * The same rules as WordPress is_email(): long domains such as .marketing pass (pure fallback
	 * when WordPress is not loaded).
	 *
	 * @param string $email Address.
	 * @return bool
	 */
	public static function is_format_ok( $email ) {
		$email = (string) $email;
		if ( function_exists( 'is_email' ) ) {
			return (bool) is_email( $email );
		}
		if ( strlen( $email ) < 6 || false === strpos( $email, '@', 1 ) ) {
			return false;
		}
		list( $local, $domain ) = explode( '@', $email, 2 );
		if ( ! preg_match( '/^[a-zA-Z0-9!#$%&\'*+\/=?^_`{|}~\.-]+$/', $local ) || preg_match( '/\.{2,}/', $domain ) ) {
			return false;
		}
		$subs = explode( '.', trim( $domain, " \t\n\r\0\x0B." ) );
		if ( count( $subs ) < 2 ) {
			return false;
		}
		foreach ( $subs as $sub ) {
			if ( trim( $sub, " \t\n\r\0\x0B-" ) !== $sub || ! preg_match( '/^[a-z0-9-]+$/i', $sub ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * "Did you mean …?" for a common domain typo, else ''.
	 *
	 * @param string $email Address.
	 * @return string
	 */
	public static function suggest( $email ) {
		$email = strtolower( trim( (string) $email ) );
		$at    = strrpos( $email, '@' );
		if ( false === $at ) {
			return '';
		}
		$domain = substr( $email, $at + 1 );
		$fixed  = '';
		if ( isset( self::TYPOS[ $domain ] ) ) {
			$fixed = self::TYPOS[ $domain ];
		} elseif ( preg_match( '/\.(con|cmo|ocm|vom|comm)$/', $domain ) ) {
			$fixed = preg_replace( '/\.(con|cmo|ocm|vom|comm)$/', '.com', $domain );
		}
		return '' !== $fixed ? substr( $email, 0, $at + 1 ) . $fixed : '';
	}

	/**
	 * An obvious fake: test@test.com, anything @example.com, a domain without a dot.
	 *
	 * @param string $email Address.
	 * @return bool
	 */
	public static function is_fake( $email ) {
		$email = strtolower( (string) $email );
		$at    = strrpos( $email, '@' );
		if ( false === $at ) {
			return true;
		}
		$local  = substr( $email, 0, $at );
		$domain = substr( $email, $at + 1 );
		if ( in_array( $domain, self::FAKE_DOMAINS, true ) || false === strpos( $domain, '.' ) ) {
			return true;
		}
		foreach ( array( 'example', 'test', 'invalid', 'localhost' ) as $tld ) {
			if ( substr( $domain, -strlen( '.' . $tld ) ) === '.' . $tld ) {
				return true;
			}
		}
		$host = explode( '.', $domain );
		return in_array( $local, array( 'test', 'fake', 'asdf', 'none', 'noemail', 'nobody', 'xxx' ), true ) && in_array( $host[0], array( 'test', 'fake', 'asdf', 'none', 'xxx' ), true );
	}

	/**
	 * Whether a domain (or its parent) is on the bundled disposable list.
	 *
	 * @param string $domain Domain.
	 * @return bool
	 */
	public static function is_disposable( $domain ) {
		$list  = self::disposable_list();
		$parts = explode( '.', strtolower( (string) $domain ) );
		for ( $n = count( $parts ); $n >= 2; $n-- ) {
			if ( isset( $list[ implode( '.', $parts ) ] ) ) {
				return true;
			}
			array_shift( $parts );
		}
		return false;
	}

	/**
	 * The disposable domains, as a set (read once per request).
	 *
	 * @return array<string,bool>
	 */
	private static function disposable_list() {
		static $set = null;
		if ( null !== $set ) {
			return $set;
		}
		$set  = array();
		$file = dirname( __DIR__, 2 ) . '/data/disposable-domains.txt';
		$text = is_readable( $file ) ? (string) file_get_contents( $file ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local bundled file.
		foreach ( explode( "\n", $text ) as $line ) {
			$line = trim( $line );
			if ( '' !== $line && '#' !== $line[0] ) {
				$set[ $line ] = true;
			}
		}
		if ( function_exists( 'apply_filters' ) ) {
			/**
			 * Filters the disposable domain set (domain => true).
			 *
			 * @param array $set Domains.
			 */
			$set = (array) apply_filters( 'qcld_wpbot_chat/disposable_domains', $set );
		}
		return $set;
	}

	/**
	 * Whether a domain can receive mail: an MX record, else an A record. Cached 7 days per domain.
	 *
	 * @param string $domain Domain.
	 * @return bool
	 */
	public static function domain_receives_mail( $domain ) {
		$domain = strtolower( trim( (string) $domain, '. ' ) );
		if ( function_exists( 'apply_filters' ) ) {
			/**
			 * Short-circuits the DNS check: return true or false to skip DNS (tests, offline sites).
			 *
			 * @param bool|null $ok     Null to run the check.
			 * @param string    $domain Domain.
			 */
			$pre = apply_filters( 'qcld_wpbot_chat/email_domain_ok', null, $domain );
			if ( null !== $pre ) {
				return (bool) $pre;
			}
		}
		// The big providers always receive mail: a DNS hiccup must never refuse them.
		if ( in_array( $domain, array( 'gmail.com', 'googlemail.com', 'outlook.com', 'hotmail.com', 'live.com', 'yahoo.com', 'icloud.com', 'me.com', 'aol.com', 'proton.me', 'protonmail.com', 'gmx.com', 'gmx.de', 'web.de', 'yandex.ru', 'mail.ru', 'qq.com', '163.com' ), true ) ) {
			return true;
		}
		$key    = 'qcld_wpbot_mx_' . md5( $domain );
		$cached = function_exists( 'get_transient' ) ? get_transient( $key ) : false;
		if ( 'yes' === $cached || 'no' === $cached ) {
			return 'yes' === $cached;
		}
		$ok = false;
		if ( function_exists( 'checkdnsrr' ) ) {
			$ok = checkdnsrr( $domain . '.', 'MX' ) || checkdnsrr( $domain . '.', 'A' ) || checkdnsrr( $domain . '.', 'AAAA' );
		} elseif ( function_exists( 'dns_get_record' ) ) {
			$ok = (bool) @dns_get_record( $domain, DNS_MX ) || (bool) @dns_get_record( $domain, DNS_A ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A failed lookup only means "no record".
		} else {
			$ok = true;
			// No DNS functions: do not block real visitors.
		}
		if ( function_exists( 'set_transient' ) ) {
			// A "no" is kept only an hour: a lookup that timed out is not a domain without mail
			// (reviewer, round 2).
			set_transient( $key, $ok ? 'yes' : 'no', $ok ? 7 * DAY_IN_SECONDS : HOUR_IN_SECONDS );
		}
		return $ok;
	}
}
