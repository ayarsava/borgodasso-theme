<?php
/**
 * Product catalog grid list (shared by PDP catalog + shop archive).
 *
 * Expected $args from borgodasso_template():
 * - products: array<int, WC_Product>
 *
 * @package Borgodasso
 *
 * @var array<int, WC_Product> $products
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$products = isset( $products ) && is_array( $products ) ? $products : array();

if ( array() === $products ) {
	return;
}
?>
<ul class="product-catalog__list">
	<?php foreach ( $products as $catalog_product ) : ?>
		<?php
		if ( ! $catalog_product instanceof WC_Product ) {
			continue;
		}

		$product_id   = $catalog_product->get_id();
		$permalink    = get_permalink( $product_id );
		$title        = $catalog_product->get_name();
		$format_label       = borgodasso_product_sale_format_label( $catalog_product );
		$format_label_short = borgodasso_product_sale_format_label_short( $catalog_product );
		$price_html         = borgodasso_product_catalog_price_html( $catalog_product );
		$image_id     = (int) $catalog_product->get_image_id();
		$image_alt    = $image_id ? (string) get_post_meta( $image_id, '_wp_attachment_image_alt', true ) : '';
		if ( '' === $image_alt ) {
			$image_alt = $title;
		}

		$hover_id = 0;
		if ( function_exists( 'get_field' ) ) {
			$hover_field = get_field( 'hover_image', $product_id );
			if ( is_numeric( $hover_field ) ) {
				$hover_id = (int) $hover_field;
			} elseif ( is_array( $hover_field ) && ! empty( $hover_field['ID'] ) ) {
				$hover_id = (int) $hover_field['ID'];
			}
		}

		if ( $hover_id > 0 && $hover_id === $image_id ) {
			$hover_id = 0;
		}

		$category_slug = borgodasso_product_shop_category_slug( $catalog_product );

		$media_class = 'product-card__media';
		if ( $hover_id > 0 ) {
			$media_class .= ' product-card__media--swap';
		}
		?>
		<li class="product-catalog__item"<?php echo '' !== $category_slug ? ' data-shop-category="' . esc_attr( $category_slug ) . '"' : ''; ?>>
			<a class="product-card" href="<?php echo esc_url( $permalink ); ?>">
				<span class="<?php echo esc_attr( $media_class ); ?>">
					<?php if ( $image_id ) : ?>
						<?php
						$blur_open = borgodasso_blur_up_open( $image_id );
						echo wp_get_attachment_image(
							$image_id,
							'large',
							false,
							array(
								'class'    => 'product-card__img',
								'alt'      => $image_alt,
								'loading'  => 'lazy',
								'decoding' => 'async',
								'sizes'    => '(min-width: 1024px) 25vw, 50vw',
							)
						);
						borgodasso_blur_up_close( $blur_open );
						?>
					<?php else : ?>
						<img
							class="product-card__img"
							src="<?php echo esc_url( wc_placeholder_img_src( 'woocommerce_single' ) ); ?>"
							alt=""
							loading="lazy"
							decoding="async"
						/>
					<?php endif; ?>

					<?php if ( $hover_id > 0 ) : ?>
						<?php
						$hover_blur = borgodasso_blur_up_open( $hover_id );
						echo wp_get_attachment_image(
							$hover_id,
							'large',
							false,
							array(
								'class'       => 'product-card__img product-card__img--swap',
								'alt'         => '',
								'aria-hidden' => 'true',
								'loading'     => 'lazy',
								'decoding'    => 'async',
								'sizes'       => '(min-width: 1024px) 25vw, 50vw',
							)
						);
						borgodasso_blur_up_close( $hover_blur );
						?>
					<?php endif; ?>
				</span>

				<span class="product-card__title"><?php echo esc_html( $title ); ?></span>

				<?php if ( '' !== $format_label || '' !== $price_html ) : ?>
					<span class="product-card__meta">
						<?php if ( '' !== $format_label ) : ?>
							<span class="product-card__format">
								<span class="product-card__format-label product-card__format-label--full"><?php echo esc_html( $format_label ); ?></span>
								<?php if ( '' !== $format_label_short ) : ?>
									<span class="product-card__format-label product-card__format-label--short"><?php echo esc_html( $format_label_short ); ?></span>
								<?php endif; ?>
							</span>
						<?php endif; ?>

						<?php if ( '' !== $price_html ) : ?>
							<span class="product-card__price"><?php echo wp_kses_post( $price_html ); ?></span>
						<?php endif; ?>
					</span>
				<?php endif; ?>
			</a>
		</li>
	<?php endforeach; ?>
</ul>
