<?php
/**
 * Features a host may leave out (packaging plan section 4.4, PK2): any module asks about a
 * feature, never about an edition or a product.
 *
 * @package QuantumCloud\WPBotCore
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'qcld_wpbot_core_feature_enabled' ) ) {
	/**
	 * Whether a feature is enabled on this site, as the primary host answers it
	 * (Host\Abstract_Host_Adapter::is_feature_enabled(); default: enabled). WPBot Pro answers from
	 * its edition (and, from packaging PK3, the licence); WPBot Free and other hosts enable everything.
	 *
	 * Feature ids are the package feature ids (botmaster build-scripts/editions.json, "features"),
	 * for example "kb-woo" or "seo-ai-search-pro".
	 *
	 * @param string $feature Feature id.
	 * @return bool
	 */
	function qcld_wpbot_core_feature_enabled( $feature ) {
		$feature = sanitize_key( (string) $feature );
		$host    = \QuantumCloud\WPBotCore\Core::instance()->host();
		$enabled = true;
		if ( '' !== $feature && is_object( $host ) && method_exists( $host, 'is_feature_enabled' ) ) {
			$enabled = (bool) $host->is_feature_enabled( $feature );
		}
		/**
		 * Whether a feature is enabled on this site.
		 *
		 * @param bool   $enabled The primary host's answer (true without a host).
		 * @param string $feature Feature id.
		 */
		return (bool) apply_filters( 'qcld_wpbot_core/feature_enabled', $enabled, $feature );
	}
}
