<?php
/**
 * WooCommerce product hooks and PDP helpers.
 *
 * Catalog model (launch):
 * - Global attributes: pa_annata, pa_formato
 * - Wine: Variable, Annata only; sell unit = Cassa da 6 (price/stock per case)
 * - Olive oil: Variable, Annata × Formato (250/500/750 ml)
 * - Pasta / legumes: Simple; sell unit = Set da 3 (default 500 g)
 * - Sale-format copy is hardcoded + TranslatePress; size comes from pa_formato / formato_display
 *
 * @package Borgodasso
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Strip default WooCommerce single-product chrome; rebuild via theme templates.
 */
function borgodasso_woocommerce_product_hooks(): void {
	remove_action( 'woocommerce_before_main_content', 'woocommerce_output_content_wrapper', 10 );
	remove_action( 'woocommerce_after_main_content', 'woocommerce_output_content_wrapper_end', 10 );
	remove_action( 'woocommerce_sidebar', 'woocommerce_get_sidebar', 10 );
	remove_action( 'woocommerce_before_main_content', 'woocommerce_breadcrumb', 20 );

	// Shop page uses the theme page header instead of the WC archive title.
	if ( function_exists( 'is_shop' ) && is_shop() && borgodasso_page_has_header() ) {
		remove_action( 'woocommerce_shop_loop_header', 'woocommerce_product_taxonomy_archive_header', 10 );
	}

	// Custom product-card grid — drop WC result count / ordering chrome.
	remove_action( 'woocommerce_before_shop_loop', 'woocommerce_result_count', 20 );
	remove_action( 'woocommerce_before_shop_loop', 'woocommerce_catalog_ordering', 30 );

	remove_action( 'woocommerce_before_single_product_summary', 'woocommerce_show_product_sale_flash', 10 );

	remove_action( 'woocommerce_single_product_summary', 'woocommerce_template_single_rating', 10 );
	remove_action( 'woocommerce_single_product_summary', 'woocommerce_template_single_price', 10 );
	remove_action( 'woocommerce_single_product_summary', 'woocommerce_template_single_excerpt', 20 );
	remove_action( 'woocommerce_single_product_summary', 'woocommerce_template_single_meta', 40 );
	remove_action( 'woocommerce_single_product_summary', 'woocommerce_template_single_sharing', 50 );

	add_action( 'woocommerce_single_product_summary', 'borgodasso_template_single_sale_line', 10 );
	add_action( 'woocommerce_single_product_summary', 'borgodasso_template_single_description', 20 );
	add_action( 'woocommerce_single_product_summary', 'borgodasso_template_single_info_rows', 40 );
	add_action( 'woocommerce_after_single_product', 'borgodasso_template_single_info_drawer', 5 );
	add_action( 'woocommerce_after_single_product', 'borgodasso_template_single_product_catalog', 20 );

	remove_action( 'woocommerce_after_single_product_summary', 'woocommerce_output_product_data_tabs', 10 );
	remove_action( 'woocommerce_after_single_product_summary', 'woocommerce_upsell_display', 15 );
	remove_action( 'woocommerce_after_single_product_summary', 'woocommerce_output_related_products', 20 );

	if ( function_exists( 'is_product' ) && is_product() ) {
		remove_action( 'woocommerce_before_single_product', 'woocommerce_output_all_notices', 10 );
		add_action( 'woocommerce_after_add_to_cart_button', 'borgodasso_print_product_add_notices', 20 );

		// PDP: Aggiungi only — hide Stripe / PayPal express checkout buttons.
		add_filter( 'wc_stripe_hide_payment_request_on_product_page', '__return_true' );
		add_filter( 'wc_stripe_load_scripts_on_product_page_when_prbs_disabled', '__return_false' );
		add_filter( 'woocommerce_paypal_payments_product_buttons_disabled', '__return_true' );
	}
}
add_action( 'wp', 'borgodasso_woocommerce_product_hooks' );

/**
 * Print WC notices under the add-to-cart button (instead of above the PDP).
 */
function borgodasso_print_product_add_notices(): void {
	if ( ! function_exists( 'wc_notice_count' ) || 0 === wc_notice_count() ) {
		return;
	}

	echo '<div class="product-pdp__notice" data-product-notice>';
	woocommerce_output_all_notices();
	echo '</div>';
}

/**
 * Body class for single product layout.
 *
 * @param string[] $classes Body classes.
 * @return string[]
 */
function borgodasso_product_body_class( array $classes ): array {
	if ( function_exists( 'is_product' ) && is_product() ) {
		$classes[] = 'is-product-page';
	}

	return $classes;
}
add_filter( 'body_class', 'borgodasso_product_body_class' );

/**
 * Add-to-cart button label (price appended in the template / JS).
 *
 * @param string $text Default label.
 * @return string
 */
function borgodasso_single_add_to_cart_text( string $text ): string {
	unset( $text );
	return __( 'AGGIUNGI', 'borgodasso' );
}
add_filter( 'woocommerce_product_single_add_to_cart_text', 'borgodasso_single_add_to_cart_text' );

/**
 * Best available PDP image size for an attachment.
 *
 * Prefers the theme size, then WordPress large, then the original file.
 *
 * @param int $attachment_id Attachment ID.
 */
function borgodasso_pdp_image_size( int $attachment_id ): string {
	if ( $attachment_id <= 0 ) {
		return 'large';
	}

	$meta = wp_get_attachment_metadata( $attachment_id );
	if ( ! is_array( $meta ) || empty( $meta['sizes'] ) || ! is_array( $meta['sizes'] ) ) {
		return 'full';
	}

	foreach ( array( 'borgodasso_pdp', 'large' ) as $size ) {
		if ( ! empty( $meta['sizes'][ $size ]['file'] ) ) {
			return $size;
		}
	}

	return 'full';
}

/**
 * Keep product-page srcset from offering the original upload.
 *
 * Retina screens otherwise pick the full file even when a large crop exists.
 *
 * @param array<int, array<string, mixed>>|false $sources       Srcset candidates.
 * @param int[]                                  $size_array    Requested size.
 * @param string                                 $image_src     Image URL.
 * @param array<string, mixed>                   $image_meta    Attachment metadata.
 * @param int                                    $attachment_id Attachment ID.
 * @return array<int, array<string, mixed>>|false
 */
function borgodasso_limit_product_image_srcset( $sources, $size_array, $image_src, $image_meta, $attachment_id ) {
	unset( $size_array, $image_src, $attachment_id );

	if ( ! is_array( $sources ) || ! function_exists( 'is_product' ) || ! is_product() ) {
		return $sources;
	}

	$filtered = $sources;

	foreach ( $filtered as $width => $source ) {
		if ( (int) $width > 1400 ) {
			unset( $filtered[ $width ] );
		}
	}

	$full_width = is_array( $image_meta ) && isset( $image_meta['width'] ) ? (int) $image_meta['width'] : 0;
	if ( $full_width > 0 && isset( $filtered[ $full_width ] ) ) {
		$without_full = $filtered;
		unset( $without_full[ $full_width ] );
		if ( array() !== $without_full ) {
			$filtered = $without_full;
		}
	}

	return array() !== $filtered ? $filtered : $sources;
}
add_filter( 'wp_calculate_image_srcset', 'borgodasso_limit_product_image_srcset', 10, 5 );

/**
 * Drop Stripe and PayPal assets on the product page.
 *
 * Express buttons are already hidden, and checkout still loads both SDKs.
 * Stripe enqueues from wp_footer, so this also runs just before footer print.
 */
function borgodasso_dequeue_product_payment_assets(): void {
	if ( ! function_exists( 'is_product' ) || ! is_product() ) {
		return;
	}

	$styles  = wp_styles();
	$scripts = wp_scripts();

	if ( $styles instanceof WP_Styles ) {
		foreach ( (array) $styles->queue as $handle ) {
			if ( borgodasso_is_product_payment_asset_handle( (string) $handle ) ) {
				wp_dequeue_style( (string) $handle );
			}
		}
	}

	if ( $scripts instanceof WP_Scripts ) {
		foreach ( (array) $scripts->queue as $handle ) {
			if ( borgodasso_is_product_payment_asset_handle( (string) $handle ) ) {
				wp_dequeue_script( (string) $handle );
			}
		}
	}
}
add_action( 'wp_enqueue_scripts', 'borgodasso_dequeue_product_payment_assets', 100 );
add_action( 'wp_print_footer_scripts', 'borgodasso_dequeue_product_payment_assets', 1 );

/**
 * Whether a registered asset belongs to Stripe or PayPal Payments.
 *
 * @param string $handle Style or script handle.
 */
function borgodasso_is_product_payment_asset_handle( string $handle ): bool {
	$handle = strtolower( $handle );

	return str_contains( $handle, 'stripe' )
		|| str_contains( $handle, 'ppcp' )
		|| str_contains( $handle, 'paypal' );
}

/**
 * Hide stock HTML on the PDP (availability still enforced at add-to-cart).
 *
 * @param string $html Stock HTML.
 * @return string
 */
function borgodasso_hide_single_stock_html( string $html ): string {
	if ( function_exists( 'is_product' ) && is_product() ) {
		return '';
	}

	return $html;
}
add_filter( 'woocommerce_get_stock_html', 'borgodasso_hide_single_stock_html' );

/**
 * Resolve the catalog parent for a product or variation.
 *
 * @param WC_Product $product Product or variation.
 */
function borgodasso_product_catalog_parent( WC_Product $product ): WC_Product {
	if ( $product->is_type( 'variation' ) ) {
		$parent_id = $product->get_parent_id();
		if ( $parent_id > 0 ) {
			$parent = wc_get_product( $parent_id );
			if ( $parent instanceof WC_Product ) {
				return $parent;
			}
		}
	}

	return $product;
}

/**
 * Unit size string for sale-format detail (e.g. “750 ml”, “500 g”).
 *
 * Sources, in order: variation `pa_formato`, static `formato_display`, category default.
 *
 * @param WC_Product $product Product or variation.
 */
function borgodasso_product_unit_size( WC_Product $product ): string {
	if ( $product->is_type( 'variation' ) ) {
		$formato = trim( (string) $product->get_attribute( 'pa_formato' ) );
		if ( '' === $formato ) {
			$formato = trim( (string) $product->get_attribute( 'formato' ) );
		}
		if ( '' !== $formato ) {
			return $formato;
		}
	}

	$parent = borgodasso_product_catalog_parent( $product );
	$static = borgodasso_product_formato_display( $parent );
	if ( '' !== $static ) {
		return $static;
	}

	$category = borgodasso_product_shop_category_slug( $parent );

	return match ( $category ) {
		'vino', 'olio' => '750 ml',
		'pasta', 'legumi' => '500 g',
		default => '',
	};
}

/**
 * Shop / catalog sale-format label (short).
 *
 * Hardcoded per category for TranslatePress (e.g. “Cassa da 6 bottiglie”).
 *
 * @param WC_Product|null $product Product or variation.
 */
function borgodasso_product_sale_format_label( $product = null ): string {
	$product = $product instanceof WC_Product ? $product : ( function_exists( 'wc_get_product' ) ? wc_get_product( get_the_ID() ) : null );
	if ( ! $product ) {
		return '';
	}

	$category = borgodasso_product_shop_category_slug( borgodasso_product_catalog_parent( $product ) );

	return match ( $category ) {
		'vino', 'olio' => __( 'Cassa da 6 bottiglie', 'borgodasso' ),
		'pasta', 'legumi' => __( 'Set da 3 confezioni', 'borgodasso' ),
		default => '',
	};
}

/**
 * Compact shop / catalog sale-format label for small cards.
 *
 * @param WC_Product|null $product Product or variation.
 */
function borgodasso_product_sale_format_label_short( $product = null ): string {
	$product = $product instanceof WC_Product ? $product : ( function_exists( 'wc_get_product' ) ? wc_get_product( get_the_ID() ) : null );
	if ( ! $product ) {
		return '';
	}

	$category = borgodasso_product_shop_category_slug( borgodasso_product_catalog_parent( $product ) );

	return match ( $category ) {
		'vino', 'olio' => __( 'Cassa da 6', 'borgodasso' ),
		'pasta', 'legumi' => __( 'Set da 3', 'borgodasso' ),
		default => '',
	};
}

/**
 * Cart / checkout / PDP sale-format detail.
 *
 * Hardcoded pattern + unit size from variation / formato_display.
 *
 * @param WC_Product|null $product Product or variation.
 */
function borgodasso_product_sale_format_detail( $product = null ): string {
	$product = $product instanceof WC_Product ? $product : ( function_exists( 'wc_get_product' ) ? wc_get_product( get_the_ID() ) : null );
	if ( ! $product ) {
		return '';
	}

	$parent   = borgodasso_product_catalog_parent( $product );
	$category = borgodasso_product_shop_category_slug( $parent );
	$size     = borgodasso_product_unit_size( $product );

	if ( 'vino' === $category || 'olio' === $category ) {
		if ( '' === $size ) {
			return __( 'Cassa da 6 bottiglie', 'borgodasso' );
		}

		/* translators: %s: bottle size, e.g. "750 ml". */
		return sprintf( __( 'Cassa da 6 (6 x %s)', 'borgodasso' ), $size );
	}

	if ( 'pasta' === $category || 'legumi' === $category ) {
		if ( '' === $size ) {
			return __( 'Set da 3 confezioni', 'borgodasso' );
		}

		/* translators: %s: pack unit size, e.g. "500 g". */
		return sprintf( __( 'Set da 3 (3 x %s)', 'borgodasso' ), $size );
	}

	return '';
}

/**
 * Inject per-variation sale format into WC variation JSON for the PDP.
 *
 * @param array<string, mixed> $data      Variation data.
 * @param WC_Product           $product   Parent variable product.
 * @param WC_Product_Variation $variation Variation.
 * @return array<string, mixed>
 */
function borgodasso_available_variation_sale_format( array $data, WC_Product $product, WC_Product_Variation $variation ): array {
	unset( $product );
	$detail                     = borgodasso_product_sale_format_detail( $variation );
	$data['sale_format_label']  = $detail; // Kept for product-pdp.ts.
	$data['sale_format_detail'] = $detail;

	return $data;
}
add_filter( 'woocommerce_available_variation', 'borgodasso_available_variation_sale_format', 10, 3 );

/**
 * Catalog card price HTML — “A partire da …” for variable products with a range.
 *
 * @param WC_Product $product Product.
 */
function borgodasso_product_catalog_price_html( WC_Product $product ): string {
	if ( $product->is_type( 'variable' ) && $product instanceof WC_Product_Variable ) {
		$min = $product->get_variation_price( 'min', true );
		$max = $product->get_variation_price( 'max', true );

		if ( '' !== $min && is_numeric( $min ) && (string) $min !== (string) $max ) {
			return wp_kses_post(
				sprintf(
					'<span class="product-card__price-prefix">%s</span> %s',
					esc_html__( 'A partire da', 'borgodasso' ),
					wc_price( (float) $min )
				)
			);
		}
	}

	return $product->get_price_html();
}

/**
 * Static formato display (wine / simple packs). Empty when Formato is a variation attribute.
 *
 * Defaults: wine → 750 ml. Optional ACF `formato_display` overrides.
 *
 * @param WC_Product|null $product Product.
 */
function borgodasso_product_formato_display( $product = null ): string {
	$product = $product instanceof WC_Product ? $product : ( function_exists( 'wc_get_product' ) ? wc_get_product( get_the_ID() ) : null );
	if ( ! $product ) {
		return '';
	}

	$parent = borgodasso_product_catalog_parent( $product );

	foreach ( $parent->get_attributes() as $attribute ) {
		if ( ! $attribute instanceof WC_Product_Attribute ) {
			continue;
		}

		$name = $attribute->get_name();
		if ( 'pa_formato' === $name || 'formato' === $name ) {
			return '';
		}
	}

	if ( function_exists( 'get_field' ) ) {
		$label = get_field( 'formato_display', $parent->get_id() );
		if ( is_string( $label ) && '' !== trim( $label ) ) {
			return trim( $label );
		}
	}

	if ( 'vino' === borgodasso_product_shop_category_slug( $parent ) ) {
		return '750 ml';
	}

	return '';
}

/**
 * Storefront label for the vintage attribute on olive oil.
 *
 * The WooCommerce attribute stays Annata. Italian oil shows Raccolta.
 * English oil shows Harvest.
 *
 * @param string          $label   Attribute label.
 * @param string          $name    Attribute name or taxonomy.
 * @param WC_Product|bool $product Product, or false when WooCommerce has none.
 * @return string
 */
function borgodasso_oil_harvest_attribute_label( $label, $name, $product ) {
	if ( is_admin() && ! wp_doing_ajax() ) {
		return $label;
	}

	$slug = function_exists( 'wc_attribute_taxonomy_slug' ) ? wc_attribute_taxonomy_slug( (string) $name ) : (string) $name;
	if ( 'annata' !== $slug && 'annata' !== strtolower( (string) $label ) ) {
		return $label;
	}

	$product_obj = $product instanceof WC_Product ? $product : null;
	if ( ! $product_obj && function_exists( 'is_product' ) && is_product() ) {
		$current = wc_get_product( get_the_ID() );
		if ( $current instanceof WC_Product ) {
			$product_obj = $current;
		}
	}

	if ( ! $product_obj instanceof WC_Product ) {
		return $label;
	}

	$parent = borgodasso_product_catalog_parent( $product_obj );
	if ( 'olio' !== borgodasso_product_shop_category_slug( $parent ) ) {
		return $label;
	}

	if ( function_exists( 'borgodasso_is_english' ) && borgodasso_is_english() ) {
		return 'Harvest';
	}

	return 'Raccolta';
}
add_filter( 'woocommerce_attribute_label', 'borgodasso_oil_harvest_attribute_label', 10, 3 );

/**
 * Visible attribute rows for a simple product (label + term names).
 *
 * Single-value attributes use the same static PDP rows as a variable product
 * with one option. Multiple terms are listed together.
 *
 * @param WC_Product $product Product.
 * @return array<int, array{label: string, value: string}>
 */
function borgodasso_product_attribute_rows( WC_Product $product ): array {
	$rows = array();

	foreach ( $product->get_attributes() as $attribute ) {
		if ( ! $attribute instanceof WC_Product_Attribute ) {
			continue;
		}

		$options = $attribute->get_options();
		if ( ! is_array( $options ) || array() === $options ) {
			continue;
		}

		$name   = $attribute->get_name();
		$labels = array();

		if ( $attribute->is_taxonomy() ) {
			foreach ( $options as $option ) {
				$term = is_numeric( $option ) ? get_term( (int) $option, $name ) : get_term_by( 'slug', (string) $option, $name );
				if ( $term instanceof WP_Term ) {
					$labels[] = $term->name;
				}
			}
		} else {
			foreach ( $options as $option ) {
				$option = trim( (string) $option );
				if ( '' !== $option ) {
					$labels[] = $option;
				}
			}
		}

		$labels = array_values( array_filter( $labels, static fn( string $label ): bool => '' !== trim( $label ) ) );
		if ( array() === $labels ) {
			continue;
		}

		$rows[] = array(
			'label' => wc_attribute_label( $name, $product ),
			'value' => implode( ', ', $labels ),
		);
	}

	return $rows;
}

/**
 * Title + price line under the product name.
 */
function borgodasso_template_single_sale_line(): void {
	global $product;

	if ( ! $product instanceof WC_Product ) {
		return;
	}

	$format     = borgodasso_product_sale_format_detail( $product );
	$price_html = $product->get_price_html();
	$has_format = '' !== $format;
	?>
	<p
		class="product-pdp__sale-line"
		data-sale-line
		data-default-format="<?php echo esc_attr( $format ); ?>"
		data-default-price="<?php echo esc_attr( $price_html ); ?>"
	>
		<span class="product-pdp__sale-format" data-sale-format<?php echo $has_format ? '' : ' hidden'; ?>><?php echo esc_html( $format ); ?></span>
		<span class="product-pdp__sale-sep" data-sale-sep aria-hidden="true"<?php echo $has_format ? '' : ' hidden'; ?>> – </span>
		<span class="product-pdp__sale-price price" data-sale-price><?php echo wp_kses_post( $price_html ); ?></span>
	</p>
	<?php
}

/**
 * Long description (product content).
 */
function borgodasso_template_single_description(): void {
	global $product;

	if ( ! $product instanceof WC_Product ) {
		return;
	}

	$description = $product->get_description();
	if ( '' === trim( wp_strip_all_tags( $description ) ) ) {
		return;
	}
	?>
	<div class="product-pdp__description">
		<?php echo wp_kses_post( wpautop( do_shortcode( $description ) ) ); ?>
	</div>
	<?php
}

/**
 * Whether this product should show Scheda tecnica (wine / olive oil).
 *
 * @param WC_Product $product Product.
 */
function borgodasso_product_shows_scheda( WC_Product $product ): bool {
	return has_term( array( 'vino', 'olio' ), 'product_cat', $product->get_id() );
}

/**
 * Flatten nutrition rows into semicolon-separated prose for mobile.
 *
 * Indented “di cui …” rows stay attached to the previous top-level item.
 *
 * @param array<int, array{label?: string, value?: string, indent?: bool}> $rows Rows.
 */
function borgodasso_product_valori_prose( array $rows ): string {
	$parts   = array();
	$current = '';

	foreach ( $rows as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}

		$label  = isset( $row['label'] ) ? trim( (string) $row['label'] ) : '';
		$value  = isset( $row['value'] ) ? trim( (string) $row['value'] ) : '';
		$indent = ! empty( $row['indent'] );
		$piece  = trim( $label . ' ' . $value );

		if ( '' === $piece ) {
			continue;
		}

		if ( $indent ) {
			$current = trim( $current . ' ' . $piece );
			continue;
		}

		if ( '' !== $current ) {
			$parts[] = $current;
		}

		$current = $piece;
	}

	if ( '' !== $current ) {
		$parts[] = $current;
	}

	return implode( '; ', $parts );
}

/**
 * Resolve a URL from an ACF file field value.
 *
 * @param mixed $file ACF file array, attachment ID, or URL string.
 */
function borgodasso_product_acf_file_url( $file ): string {
	if ( is_array( $file ) && ! empty( $file['url'] ) ) {
		return (string) $file['url'];
	}

	if ( is_numeric( $file ) ) {
		$url = wp_get_attachment_url( (int) $file );
		return is_string( $url ) ? $url : '';
	}

	if ( is_string( $file ) ) {
		return trim( $file );
	}

	return '';
}

/**
 * Scheda tecnica PDF URL for the current language (ENG when English, else ITA; ENG falls back to ITA).
 *
 * @param array<string, mixed> $row Schede tecniche repeater row.
 */
function borgodasso_product_scheda_url_for_language( array $row ): string {
	$it = borgodasso_product_acf_file_url( $row['file'] ?? null );

	if ( function_exists( 'borgodasso_is_english' ) && borgodasso_is_english() ) {
		$en = borgodasso_product_acf_file_url( $row['file_en'] ?? null );
		if ( '' !== $en ) {
			return $en;
		}
	}

	return $it;
}

/**
 * Collect PDP side-panel field data.
 *
 * @param WC_Product $product Product.
 * @return array{
 *   show_scheda: bool,
 *   schede: array<int, array{annata: string, url: string}>,
 *   varieta: string,
 *   ingredienti: string,
 *   valori_title: string,
 *   valori_rows: array<int, array{label: string, value: string, indent: bool}>
 * }
 */
function borgodasso_product_info_panel_data( WC_Product $product ): array {
	$product_id   = $product->get_id();
	$show_scheda  = borgodasso_product_shows_scheda( $product );
	$schede       = array();
	$varieta      = '';
	$ingredienti  = '';
	$valori_title = '';
	$valori_rows  = array();

	if ( ! function_exists( 'get_field' ) ) {
		return array(
			'show_scheda'  => $show_scheda,
			'schede'       => $schede,
			'varieta'      => $varieta,
			'ingredienti'  => $ingredienti,
			'valori_title' => $valori_title,
			'valori_rows'  => $valori_rows,
		);
	}

	if ( $show_scheda ) {
		$raw_schede = get_field( 'schede_tecniche', $product_id );
		if ( is_array( $raw_schede ) ) {
			foreach ( $raw_schede as $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				$year = isset( $row['annata'] ) ? trim( (string) $row['annata'] ) : '';
				$url  = borgodasso_product_scheda_url_for_language( $row );
				if ( '' === $year || '' === $url ) {
					continue;
				}
				$schede[] = array(
					'annata' => $year,
					'url'    => $url,
				);
			}
		}
	}

	$varieta_raw = get_field( 'varieta', $product_id );
	if ( is_string( $varieta_raw ) ) {
		$varieta = trim( $varieta_raw );
	}

	$ingredienti_raw = get_field( 'ingredienti', $product_id );
	if ( is_string( $ingredienti_raw ) ) {
		$ingredienti = $ingredienti_raw;
	}

	$title_raw = get_field( 'valori_nutrizionali_title', $product_id );
	if ( is_string( $title_raw ) && '' !== trim( $title_raw ) ) {
		$valori_title = trim( $title_raw );
	}

	$raw_rows = get_field( 'valori_nutrizionali_rows', $product_id );
	if ( is_array( $raw_rows ) ) {
		foreach ( $raw_rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$label = isset( $row['label'] ) ? trim( (string) $row['label'] ) : '';
			$value = isset( $row['value'] ) ? trim( (string) $row['value'] ) : '';
			if ( '' === $label && '' === $value ) {
				continue;
			}
			$valori_rows[] = array(
				'label'  => $label,
				'value'  => $value,
				'indent' => ! empty( $row['indent'] ),
			);
		}
	}

	return array(
		'show_scheda'  => $show_scheda,
		'schede'       => $schede,
		'varieta'      => $varieta,
		'ingredienti'  => $ingredienti,
		'valori_title' => $valori_title,
		'valori_rows'  => $valori_rows,
	);
}

/**
 * Scheda tecnica / ingredienti / valori nutrizionali rows + side panel.
 */
function borgodasso_template_single_info_rows(): void {
	global $product;

	if ( ! $product instanceof WC_Product ) {
		return;
	}

	$data            = borgodasso_product_info_panel_data( $product );
	$has_scheda      = $data['show_scheda'] && ! empty( $data['schede'] );
	$has_ingredienti = '' !== trim( wp_strip_all_tags( $data['ingredienti'] ) );
	$has_valori      = ! empty( $data['valori_rows'] );
	$has_panel       = $has_scheda
		|| '' !== $data['varieta']
		|| $has_ingredienti
		|| $has_valori;

	$rows = array();

	if ( $data['show_scheda'] ) {
		$rows[] = array(
			'id'      => 'scheda',
			'label'   => __( 'Scheda tecnica', 'borgodasso' ),
			'enabled' => $has_scheda,
		);
	}

	$rows[] = array(
		'id'      => 'ingredienti',
		'label'   => __( 'Ingredienti', 'borgodasso' ),
		'enabled' => $has_ingredienti,
	);

	$rows[] = array(
		'id'      => 'valori',
		'label'   => __( 'Valori nutrizionali', 'borgodasso' ),
		'enabled' => $has_valori,
	);
	?>
	<div class="product-pdp__info" data-product-info>
		<?php foreach ( $rows as $row ) : ?>
			<div class="product-pdp__info-item<?php echo $row['enabled'] ? '' : ' is-empty'; ?>">
				<?php if ( $row['enabled'] && $has_panel ) : ?>
					<button
						type="button"
						class="product-pdp__info-trigger"
						data-product-info-open
						data-product-info-section="<?php echo esc_attr( $row['id'] ); ?>"
						aria-expanded="false"
						aria-controls="product-info-drawer-panel"
					>
						<span class="product-pdp__info-label"><?php echo esc_html( $row['label'] ); ?></span>
						<?php
						borgodasso_template(
							'objects/svg',
							array(
								'name'  => 'arrow',
								'class' => 'product-pdp__info-icon',
							)
						);
						?>
					</button>
				<?php else : ?>
					<div class="product-pdp__info-trigger is-disabled" aria-disabled="true">
						<span class="product-pdp__info-label"><?php echo esc_html( $row['label'] ); ?></span>
						<?php
						borgodasso_template(
							'objects/svg',
							array(
								'name'  => 'arrow',
								'class' => 'product-pdp__info-icon',
							)
						);
						?>
					</div>
				<?php endif; ?>
			</div>
		<?php endforeach; ?>
	</div>
	<?php
}

/**
 * Render the product info side drawer (outside the summary for fixed positioning).
 */
function borgodasso_template_single_info_drawer(): void {
	global $product;

	if ( ! $product instanceof WC_Product ) {
		return;
	}

	$data            = borgodasso_product_info_panel_data( $product );
	$has_scheda      = $data['show_scheda'] && ! empty( $data['schede'] );
	$has_ingredienti = '' !== trim( wp_strip_all_tags( $data['ingredienti'] ) );
	$has_valori      = ! empty( $data['valori_rows'] );
	$has_panel       = $has_scheda
		|| '' !== $data['varieta']
		|| $has_ingredienti
		|| $has_valori;

	if ( ! $has_panel ) {
		return;
	}

	borgodasso_template(
		'components/product-info-panel',
		array(
			'product_id'   => $product->get_id(),
			'show_scheda'  => $data['show_scheda'],
			'schede'       => $data['schede'],
			'varieta'      => $data['varieta'],
			'ingredienti'  => $data['ingredienti'],
			'valori_title' => $data['valori_title'],
			'valori_rows'  => $data['valori_rows'],
		)
	);
}

/**
 * Format price for the add-to-cart label.
 *
 * @param string|float $price Raw price.
 */
function borgodasso_format_add_button_price( $price ): string {
	if ( '' === $price || null === $price ) {
		return '';
	}

	return html_entity_decode( wp_strip_all_tags( wc_price( (float) $price ) ), ENT_QUOTES, 'UTF-8' );
}

/**
 * Product category slug order for the catalog grid.
 *
 * @return string[]
 */
function borgodasso_product_catalog_category_slugs(): array {
	return array( 'vino', 'pasta', 'legumi', 'olio' );
}

/**
 * Mobile shop filters, in the order shown on /shop.
 *
 * @return array<int, array{slug: string, label: string}>
 */
function borgodasso_shop_nav_items(): array {
	$items = array(
		array(
			'slug'  => 'all',
			'label' => __( 'Tutti', 'borgodasso' ),
		),
	);

	$labels = array(
		'vino'   => __( 'Vini', 'borgodasso' ),
		'olio'   => __( 'Olio', 'borgodasso' ),
		'pasta'  => __( 'Pasta', 'borgodasso' ),
		'legumi' => __( 'Legumi', 'borgodasso' ),
	);

	foreach ( $labels as $slug => $label ) {
		$term = get_term_by( 'slug', $slug, 'product_cat' );

		if ( ! $term instanceof WP_Term || (int) $term->count < 1 ) {
			continue;
		}

		$items[] = array(
			'slug'  => $slug,
			'label' => $label,
		);
	}

	return $items;
}

/**
 * Catalog category used by the mobile shop filter.
 *
 * @param WC_Product $product Product.
 */
function borgodasso_product_shop_category_slug( WC_Product $product ): string {
	$terms = get_the_terms( $product->get_id(), 'product_cat' );

	if ( ! is_array( $terms ) ) {
		return '';
	}

	$slugs = array();

	foreach ( $terms as $term ) {
		if ( $term instanceof WP_Term ) {
			$slugs[] = $term->slug;
		}
	}

	foreach ( array( 'vino', 'olio', 'pasta', 'legumi' ) as $slug ) {
		if ( in_array( $slug, $slugs, true ) ) {
			return $slug;
		}
	}

	return '';
}

/**
 * All published products ordered by catalog categories.
 *
 * Products in vino → pasta → legumi → olio come first (in that order).
 * Any other visible products (e.g. uncategorized) are appended after.
 *
 * @return array<int, WC_Product>
 */
function borgodasso_get_catalog_products(): array {
	$ordered = array();

	foreach ( borgodasso_get_catalog_product_ids() as $product_id ) {
		$product = wc_get_product( $product_id );
		if ( $product instanceof WC_Product && $product->is_visible() ) {
			$ordered[] = $product;
		}
	}

	return $ordered;
}

/**
 * Cached catalog product IDs in shop order.
 *
 * @return int[]
 */
function borgodasso_get_catalog_product_ids(): array {
	$cached = get_transient( 'borgodasso_catalog_product_ids' );
	if ( is_array( $cached ) ) {
		return array_values( array_filter( array_map( 'intval', $cached ) ) );
	}

	$ids      = array();
	$seen_ids = array();

	$append_ids = static function ( array $product_ids ) use ( &$ids, &$seen_ids ): void {
		foreach ( $product_ids as $product_id ) {
			$product_id = (int) $product_id;
			if ( $product_id <= 0 || isset( $seen_ids[ $product_id ] ) ) {
				continue;
			}

			$seen_ids[ $product_id ] = true;
			$ids[]                   = $product_id;
		}
	};

	foreach ( borgodasso_product_catalog_category_slugs() as $slug ) {
		$query = new WP_Query(
			array(
				'post_type'              => 'product',
				'post_status'            => 'publish',
				'posts_per_page'         => -1,
				'orderby'                => array(
					'menu_order' => 'ASC',
					'title'      => 'ASC',
				),
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
				'tax_query'              => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
					array(
						'taxonomy' => 'product_cat',
						'field'    => 'slug',
						'terms'    => $slug,
					),
				),
			)
		);

		$append_ids( $query->posts );
	}

	$remaining = new WP_Query(
		array(
			'post_type'              => 'product',
			'post_status'            => 'publish',
			'posts_per_page'         => -1,
			'orderby'                => array(
				'menu_order' => 'ASC',
				'title'      => 'ASC',
			),
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
			'post__not_in'           => array_keys( $seen_ids ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in
		)
	);

	$append_ids( $remaining->posts );
	set_transient( 'borgodasso_catalog_product_ids', $ids, 12 * HOUR_IN_SECONDS );

	return $ids;
}

/**
 * Drop the catalog ID cache after product edits.
 *
 * @param int $post_id Product or variation ID.
 */
function borgodasso_flush_catalog_product_ids( int $post_id = 0 ): void {
	if ( $post_id > 0 ) {
		$post_type = get_post_type( $post_id );
		if ( ! in_array( $post_type, array( 'product', 'product_variation' ), true ) ) {
			return;
		}
	}

	delete_transient( 'borgodasso_catalog_product_ids' );
}
add_action( 'save_post_product', 'borgodasso_flush_catalog_product_ids' );
add_action( 'save_post_product_variation', 'borgodasso_flush_catalog_product_ids' );
add_action( 'woocommerce_update_product', 'borgodasso_flush_catalog_product_ids' );
add_action( 'woocommerce_product_set_stock', 'borgodasso_flush_catalog_product_ids_on_stock' );
add_action( 'before_delete_post', 'borgodasso_flush_catalog_product_ids' );
add_action( 'acf/save_post', 'borgodasso_flush_catalog_product_ids_on_acf', 20 );

/**
 * Flush catalog IDs when ACF saves a product.
 *
 * @param int|string $post_id Post ID from ACF.
 */
function borgodasso_flush_catalog_product_ids_on_acf( $post_id ): void {
	borgodasso_flush_catalog_product_ids( (int) $post_id );
}

/**
 * Flush catalog IDs after WooCommerce updates stock.
 *
 * @param WC_Product|mixed $product Product whose stock changed.
 */
function borgodasso_flush_catalog_product_ids_on_stock( $product ): void {
	$product_id = $product instanceof WC_Product ? $product->get_id() : 0;
	borgodasso_flush_catalog_product_ids( $product_id );
}

/**
 * Render the “Tutti i prodotti” catalog below the single product.
 */
function borgodasso_template_single_product_catalog(): void {
	if ( ! function_exists( 'is_product' ) || ! is_product() ) {
		return;
	}

	$products = borgodasso_get_catalog_products();
	if ( array() === $products ) {
		return;
	}

	borgodasso_template(
		'components/product-catalog',
		array(
			'products' => $products,
		)
	);
}
