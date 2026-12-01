<?php
/**
 * Local WooCommerce Product Validation Rules & Weighted Catalog Health Score.
 *
 * Zero AI, zero external APIs, zero automatic product mutations.
 * Uses official WooCommerce product APIs supporting Simple, Variable, Grouped, and External products.
 *
 * @package StorePilot\CatalogChecker
 */

declare(strict_types=1);

namespace StorePilot\CatalogChecker;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Validation_Rules {

	/**
	 * Evaluate all enabled validation rules for a single WooCommerce product.
	 *
	 * @param \WC_Product          $product       WooCommerce product object.
	 * @param array<string, mixed> $settings      Catalog Checker settings.
	 * @param array<string, int>   $sku_counts    Optional precomputed map of lowercase SKU => count.
	 * @return array<int, array<string, mixed>>   List of detected issues formatted for Action Center.
	 */
	public function evaluate_product( \WC_Product $product, array $settings, array $sku_counts = array() ): array {
		$issues     = array();
		$product_id = $product->get_id();
		$name       = $product->get_name();
		$type       = $product->get_type();
		$edit_url   = '/wp-admin/post.php?post=' . $product_id . '&action=edit';

		// A. Product Image Checks.
		if ( ! empty( $settings['check_missing_image'] ) ) {
			$thumb_id = absint( $product->get_image_id() );
			if ( 0 === $thumb_id ) {
				$issues[] = $this->make_issue(
					'catalog.missing_image',
					'warning',
					$product_id,
					sprintf( __( 'تصویر شاخص محصول «%s» تنظیم نشده است', 'storepilot-catalog-checker' ), $name ),
					__( 'این محصول هیچ تصویر شاخصی ندارد و در فروشگاه بدون عکس نمایش داده می‌شود.', 'storepilot-catalog-checker' ),
					__( 'یک تصویر شاخص باکیفیت برای این محصول بارگذاری کنید.', 'storepilot-catalog-checker' ),
					__( 'محصولات بدون تصویر نرخ کلیک و فروش بسیار پایین‌تری دارند.', 'storepilot-catalog-checker' ),
					$edit_url,
					'missing_image'
				);
			} else {
				$attachment = get_post( $thumb_id );
				$file_path  = get_attached_file( $thumb_id );
				if ( ! $attachment || 'attachment' !== $attachment->post_type || ( is_string( $file_path ) && '' !== $file_path && ! file_exists( $file_path ) ) ) {
					$issues[] = $this->make_issue(
						'catalog.broken_image',
						'critical',
						$product_id,
						sprintf( __( 'تصویر شاخص محصول «%s» در دسترس نیست', 'storepilot-catalog-checker' ), $name ),
						__( 'فایل پیوست تصویر شاخص این محصول حذف شده یا خراب است.', 'storepilot-catalog-checker' ),
						__( 'تصویر شاخص جدیدی برای محصول انتخاب و ذخیره کنید.', 'storepilot-catalog-checker' ),
						__( 'تصویر شکسته باعث بی‌اعتمادی مشتریان و افت ظاهر صفحات فروشگاه می‌شود.', 'storepilot-catalog-checker' ),
						$edit_url,
						'missing_image'
					);
				}
			}
		}

		if ( ! empty( $settings['check_gallery_info'] ) ) {
			$gallery = $product->get_gallery_image_ids();
			if ( empty( $gallery ) ) {
				$issues[] = $this->make_issue(
					'catalog.missing_gallery',
					'info',
					$product_id,
					sprintf( __( 'محصول «%s» تصویر گالری ندارد', 'storepilot-catalog-checker' ), $name ),
					__( 'برای این محصول هیچ تصویر اضافه‌ای در گالری ثبت نشده است.', 'storepilot-catalog-checker' ),
					__( 'در صورت امکان چند تصویر از زوایای مختلف به گالری اضافه کنید.', 'storepilot-catalog-checker' ),
					__( 'تصاویر بیشتر به تصمیم‌گیری سریع‌تر مشتری کمک می‌کند.', 'storepilot-catalog-checker' ),
					$edit_url,
					'missing_image'
				);
			}
		}

		// B. Product Title Checks.
		if ( ! empty( $settings['check_title'] ) ) {
			$trimmed_title = trim( wp_strip_all_tags( $name ) );
			$min_len       = max( 2, absint( $settings['min_title_length'] ?? 5 ) );
			if ( '' === $trimmed_title ) {
				$issues[] = $this->make_issue(
					'catalog.empty_title',
					'critical',
					$product_id,
					sprintf( __( 'محصول #%d بدون عنوان است', 'storepilot-catalog-checker' ), $product_id ),
					__( 'نام محصول خالی است و در فروشگاه و موتورهای جستجو به‌درستی نمایش داده نمی‌شود.', 'storepilot-catalog-checker' ),
					__( 'یک نام واضح و توصیفی برای محصول وارد کنید.', 'storepilot-catalog-checker' ),
					__( 'عنوان محصول مهم‌ترین عامل شناسایی کالا برای مشتری و سئو است.', 'storepilot-catalog-checker' ),
					$edit_url,
					'description'
				);
			} elseif ( mb_strlen( $trimmed_title ) < $min_len ) {
				$issues[] = $this->make_issue(
					'catalog.short_title',
					'warning',
					$product_id,
					sprintf( __( 'عنوان محصول «%s» بیش از حد کوتاه است', 'storepilot-catalog-checker' ), $trimmed_title ),
					sprintf( __( 'طول عنوان محصول کمتر از حداقل تنظیم‌شده (%d کاراکتر) است.', 'storepilot-catalog-checker' ), $min_len ),
					__( 'عنوان را با مشخصات کلیدی (مدل، رنگ یا برند) کامل‌تر کنید.', 'storepilot-catalog-checker' ),
					__( 'عنوان‌های خیلی کوتاه جستجوی مشتریان را دشوار می‌کنند.', 'storepilot-catalog-checker' ),
					$edit_url,
					'description'
				);
			}
		}

		// C. Description Checks.
		if ( ! empty( $settings['check_description'] ) ) {
			if ( '' === trim( wp_strip_all_tags( (string) $product->get_description() ) ) ) {
				$issues[] = $this->make_issue(
					'catalog.missing_description',
					'warning',
					$product_id,
					sprintf( __( 'توضیحات محصول «%s» خالی است', 'storepilot-catalog-checker' ), $name ),
					__( 'برای این محصول هیچ توضیح کاملی ثبت نشده است.', 'storepilot-catalog-checker' ),
					__( 'ویژگی‌ها، ابعاد و راهنمای استفاده محصول را در بخش توضیحات اضافه کنید.', 'storepilot-catalog-checker' ),
					__( 'توضیحات کامل باعث کاهش سوالات تکراری و کاهش مرجوعی سفارش‌ها می‌شود.', 'storepilot-catalog-checker' ),
					$edit_url,
					'description'
				);
			}
		}

		if ( ! empty( $settings['check_short_description'] ) ) {
			if ( '' === trim( wp_strip_all_tags( (string) $product->get_short_description() ) ) ) {
				$issues[] = $this->make_issue(
					'catalog.missing_short_description',
					'info',
					$product_id,
					sprintf( __( 'توضیح کوتاه محصول «%s» خالی است', 'storepilot-catalog-checker' ), $name ),
					__( 'خلاصه ویژگی‌های محصول در کنار دکمه افزودن به سبد خرید خالی است.', 'storepilot-catalog-checker' ),
					__( 'دو تا سه نکته کلیدی محصول را در توضیح کوتاه بنویسید.', 'storepilot-catalog-checker' ),
					__( 'توضیح کوتاه به تصمیم‌گیری فوری خریدار در بالای صفحه کمک می‌کند.', 'storepilot-catalog-checker' ),
					$edit_url,
					'description'
				);
			}
		}

		// D. SKU Checks.
		$sku = trim( (string) $product->get_sku() );
		if ( ! empty( $settings['check_missing_sku'] ) && '' === $sku ) {
			$issues[] = $this->make_issue(
				'catalog.missing_sku',
				'warning',
				$product_id,
				sprintf( __( 'شناسه کالا (SKU) برای «%s» ثبت نشده است', 'storepilot-catalog-checker' ), $name ),
				__( 'این محصول فاقد کد انبارداری (SKU) است.', 'storepilot-catalog-checker' ),
				__( 'یک کد یکتای SKU در تب «انبار» محصول وارد کنید.', 'storepilot-catalog-checker' ),
				__( 'داشتن SKU مدیریت انبار، حسابداری و همگام‌سازی سفارش‌ها را ساده و بدون خطا می‌کند.', 'storepilot-catalog-checker' ),
				$edit_url,
				'sku'
			);
		}

		if ( ! empty( $settings['check_duplicate_sku'] ) && '' !== $sku ) {
			$is_dup = $this->is_sku_duplicated( $sku, $product_id, $sku_counts );
			if ( $is_dup ) {
				$issues[] = $this->make_issue(
					'catalog.duplicate_sku',
					'warning',
					$product_id,
					sprintf( __( 'شناسه کالای تکراری (%1$s) در محصول «%2$s»', 'storepilot-catalog-checker' ), $sku, $name ),
					sprintf( __( 'کد کالای %s در بیش از یک محصول فروشگاه استفاده شده است.', 'storepilot-catalog-checker' ), $sku ),
					__( 'برای هر محصول یک کد SKU کاملاً یکتا تعیین کنید.', 'storepilot-catalog-checker' ),
					__( 'SKU تکراری می‌تواند باعث اشتباه در ارسال کالا و گزارش‌های انبار شود.', 'storepilot-catalog-checker' ),
					$edit_url,
					'sku'
				);
			}
		}

		// E. Price Checks (Type-aware: skips parent variable/grouped false positives).
		if ( ! empty( $settings['check_prices'] ) ) {
			$issues = array_merge( $issues, $this->evaluate_prices( $product, $edit_url ) );
		}

		// F. Stock Checks (Respects WooCommerce stock management settings).
		if ( ! empty( $settings['check_stock'] ) ) {
			$issues = array_merge( $issues, $this->evaluate_stock( $product, $edit_url ) );
		}

		// G. Category Checks.
		if ( ! empty( $settings['check_categories'] ) && 'publish' === $product->get_status() ) {
			$cat_ids     = array_map( 'absint', $product->get_category_ids() );
			$default_cat = absint( get_option( 'default_product_cat', 0 ) );

			if ( empty( $cat_ids ) ) {
				$issues[] = $this->make_issue(
					'catalog.missing_category',
					'warning',
					$product_id,
					sprintf( __( 'محصول «%s» بدون دسته‌بندی است', 'storepilot-catalog-checker' ), $name ),
					__( 'این محصول منتشرشده به هیچ دسته‌بندی فروشگاهی متصل نیست.', 'storepilot-catalog-checker' ),
					__( 'حداقل یک دسته‌بندی مرتبط برای محصول انتخاب کنید.', 'storepilot-catalog-checker' ),
					__( 'مشتریان در منوهای دسته‌بندی فروشگاه این محصول را نخواهند دید.', 'storepilot-catalog-checker' ),
					$edit_url,
					'category'
				);
			} elseif ( ! empty( $settings['check_default_category'] ) && $default_cat > 0 && 1 === count( $cat_ids ) && $cat_ids[0] === $default_cat ) {
				$issues[] = $this->make_issue(
					'catalog.default_category_only',
					'info',
					$product_id,
					sprintf( __( 'محصول «%s» فقط در دسته پیش‌فرض (دسته‌بندی نشده) است', 'storepilot-catalog-checker' ), $name ),
					__( 'این محصول هنوز به دسته‌بندی تخصصی خودش منتقل نشده است.', 'storepilot-catalog-checker' ),
					__( 'دسته‌بندی مناسب محصول را انتخاب و دسته پیش‌فرض را بردارید.', 'storepilot-catalog-checker' ),
					__( 'دسته‌بندی دقیق تجربه جستجو و فیلتر محصولات را برای خریداران بهبود می‌بخشد.', 'storepilot-catalog-checker' ),
					$edit_url,
					'category'
				);
			}
		}

		// H. Variable Product Variation Checks.
		if ( 'variable' === $type && ! empty( $settings['check_variations'] ) && $product instanceof \WC_Product_Variable ) {
			$issues = array_merge( $issues, $this->evaluate_variations( $product, $settings, $edit_url ) );
		}

		// I. Optional Product Attributes Checks.
		if ( ! empty( $settings['check_attributes'] ) ) {
			$attributes = $product->get_attributes();
			if ( empty( $attributes ) ) {
				$issues[] = $this->make_issue(
					'catalog.missing_attributes',
					'info',
					$product_id,
					sprintf( __( 'محصول «%s» فاقد ویژگی (Attribute) است', 'storepilot-catalog-checker' ), $name ),
					__( 'هیچ ویژگی فنی یا فیلترپذیری برای این محصول تعریف نشده است.', 'storepilot-catalog-checker' ),
					__( 'در صورت نیاز ویژگی‌هایی مانند سایز، رنگ یا جنس را اضافه کنید.', 'storepilot-catalog-checker' ),
					__( 'ویژگی‌ها امکان مقایسه و فیلتر سریع محصولات را فراهم می‌کنند.', 'storepilot-catalog-checker' ),
					$edit_url,
					'description'
				);
			} else {
				foreach ( $attributes as $attr ) {
					if ( $attr instanceof \WC_Product_Attribute && empty( $attr->get_options() ) ) {
						$issues[] = $this->make_issue(
							'catalog.empty_attribute_value',
							'info',
							$product_id,
							sprintf( __( 'مقدار ویژگی خالی در محصول «%s»', 'storepilot-catalog-checker' ), $name ),
							__( 'یکی از ویژگی‌های تعریف‌شده برای این محصول هیچ مقداری ندارد.', 'storepilot-catalog-checker' ),
							__( 'مقدار ویژگی را تکمیل یا ویژگی اضافی را حذف کنید.', 'storepilot-catalog-checker' ),
							__( 'ویژگی‌های خالی باعث نمایش ناقص جدول مشخصات محصول می‌شوند.', 'storepilot-catalog-checker' ),
							$edit_url,
							'description'
						);
						break;
					}
				}
			}
		}

		return $issues;
	}

	/**
	 * Evaluate regular/sale prices accurately across Simple, External, Grouped, and Variable products.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function evaluate_prices( \WC_Product $product, string $edit_url ): array {
		$issues     = array();
		$product_id = $product->get_id();
		$name       = $product->get_name();
		$type       = $product->get_type();

		// Parent variable/grouped products derive prices from children; avoid false positives.
		if ( 'variable' === $type || 'grouped' === $type ) {
			return $issues;
		}

		$raw_regular = $product->get_regular_price();
		$raw_sale    = $product->get_sale_price();

		$has_regular = '' !== (string) $raw_regular;
		$has_sale    = '' !== (string) $raw_sale;

		if ( ! $has_regular && ! $has_sale ) {
			$issues[] = $this->make_issue(
				'catalog.missing_price',
				'critical',
				$product_id,
				sprintf( __( 'قیمت محصول «%s» وارد نشده است', 'storepilot-catalog-checker' ), $name ),
				__( 'این محصول هیچ قیمت عادی ندارد و مشتریان نمی‌توانند آن را خریداری کنند.', 'storepilot-catalog-checker' ),
				__( 'قیمت عادی محصول را در بخش «اطلاعات محصول ← همگانی» وارد کنید.', 'storepilot-catalog-checker' ),
				__( 'محصول بدون قیمت از چرخه فروش خارج است و درآمد فروشگاه را کاهش می‌دهد.', 'storepilot-catalog-checker' ),
				$edit_url,
				'invalid_price'
			);
			return $issues;
		}

		if ( ! $has_regular && $has_sale ) {
			$issues[] = $this->make_issue(
				'catalog.sale_without_regular',
				'critical',
				$product_id,
				sprintf( __( 'قیمت حراج بدون قیمت عادی در «%s»', 'storepilot-catalog-checker' ), $name ),
				__( 'قیمت فروش ویژه ثبت شده اما قیمت عادی محصول خالی است.', 'storepilot-catalog-checker' ),
				__( 'ابتدا قیمت عادی محصول را ثبت کرده و سپس قیمت فروش ویژه را تنظیم کنید.', 'storepilot-catalog-checker' ),
				__( 'نبود قیمت عادی باعث نمایش نادرست تخفیف یا غیرقابل خرید شدن محصول می‌شود.', 'storepilot-catalog-checker' ),
				$edit_url,
				'invalid_price'
			);
			return $issues;
		}

		if ( ! is_numeric( $raw_regular ) || (float) $raw_regular < 0 || ( $has_sale && ( ! is_numeric( $raw_sale ) || (float) $raw_sale < 0 ) ) ) {
			$issues[] = $this->make_issue(
				'catalog.invalid_price',
				'critical',
				$product_id,
				sprintf( __( 'قیمت نامعتبر یا منفی در محصول «%s»', 'storepilot-catalog-checker' ), $name ),
				__( 'مقدار قیمت ثبت‌شده برای این محصول عددی نامعتبر یا منفی است.', 'storepilot-catalog-checker' ),
				__( 'قیمت عادی و فروش ویژه محصول را با عدد معتبر و غیرمنفی اصلاح کنید.', 'storepilot-catalog-checker' ),
				__( 'قیمت اشتباه می‌تواند باعث خطای درگاه پرداخت یا ضرر مستقیم فروشگاه شود.', 'storepilot-catalog-checker' ),
				$edit_url,
				'invalid_price'
			);
			return $issues;
		}

		if ( $has_sale && (float) $raw_sale >= (float) $raw_regular ) {
			$issues[] = $this->make_issue(
				'catalog.invalid_sale_price',
				'warning',
				$product_id,
				sprintf( __( 'قیمت فروش ویژه بیشتر یا مساوی قیمت عادی در «%s»', 'storepilot-catalog-checker' ), $name ),
				__( 'قیمت حراج این محصول کمتر از قیمت عادی نیست.', 'storepilot-catalog-checker' ),
				__( 'قیمت فروش ویژه را کمتر از قیمت عادی تنظیم یا آن را پاک کنید.', 'storepilot-catalog-checker' ),
				__( 'تخفیف نادرست اعتماد مشتری را کاهش می‌دهد و برچسب تخفیف اشتباه نمایش می‌دهد.', 'storepilot-catalog-checker' ),
				$edit_url,
				'invalid_price'
			);
		}

		if ( $product->is_purchasable() && (float) $raw_regular <= 0 ) {
			$issues[] = $this->make_issue(
				'catalog.purchasable_invalid_price',
				'critical',
				$product_id,
				sprintf( __( 'محصول «%s» با قیمت صفر قابل خرید است', 'storepilot-catalog-checker' ), $name ),
				__( 'این محصول با قیمت ۰ قابل افزودن به سبد خرید است. اگر رایگان نیست، قیمت آن را بررسی کنید.', 'storepilot-catalog-checker' ),
				__( 'قیمت صحیح محصول را وارد کنید یا در صورت رایگان نبودن، وضعیت آن را به پیش‌نویس تغییر دهید.', 'storepilot-catalog-checker' ),
				__( 'ثبت سفارش با مبلغ صفر می‌تواند موجب ضرر مالی ناخواسته شود.', 'storepilot-catalog-checker' ),
				$edit_url,
				'invalid_price'
			);
		}

		return $issues;
	}

	/**
	 * Evaluate stock consistency while respecting WooCommerce stock management settings.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function evaluate_stock( \WC_Product $product, string $edit_url ): array {
		$issues     = array();
		$product_id = $product->get_id();
		$name       = $product->get_name();
		$managing   = $product->managing_stock();
		$status     = (string) $product->get_stock_status();
		$qty        = $product->get_stock_quantity();

		if ( $managing ) {
			if ( null !== $qty && $qty < 0 ) {
				$issues[] = $this->make_issue(
					'catalog.negative_stock',
					'critical',
					$product_id,
					sprintf( __( 'موجودی منفی در محصول «%s»', 'storepilot-catalog-checker' ), $name ),
					sprintf( __( 'تعداد موجودی ثبت‌شده در انبار (%d) منفی است.', 'storepilot-catalog-checker' ), (int) $qty ),
					__( 'موجودی واقعی انبار را بررسی کرده و عدد صحیح را در تب «انبار» ثبت کنید.', 'storepilot-catalog-checker' ),
					__( 'موجودی منفی نشانه ناهماهنگی انبار یا فروش بیش از موجودی است.', 'storepilot-catalog-checker' ),
					$edit_url,
					'stock'
				);
			} elseif ( 'instock' === $status && null !== $qty && $qty <= 0 && ! $product->backorders_allowed() ) {
				$issues[] = $this->make_issue(
					'catalog.stock_in_with_zero',
					'critical',
					$product_id,
					sprintf( __( 'ناسازگاری موجودی محصول «%s» (موجود با تعداد صفر)', 'storepilot-catalog-checker' ), $name ),
					__( 'وضعیت محصول «موجود در انبار» است در حالی که تعداد موجودی آن صفر و پیش‌خرید غیرفعال است.', 'storepilot-catalog-checker' ),
					__( 'تعداد موجودی را به‌روزرسانی کنید یا وضعیت انبار را به «ناموجود» تغییر دهید.', 'storepilot-catalog-checker' ),
					__( 'این تناقض باعث خطای مشتری در مرحله سبد خرید می‌شود.', 'storepilot-catalog-checker' ),
					$edit_url,
					'stock'
				);
			} elseif ( 'outofstock' === $status && null !== $qty && $qty > 0 ) {
				$issues[] = $this->make_issue(
					'catalog.stock_out_with_positive',
					'warning',
					$product_id,
					sprintf( __( 'ناسازگاری موجودی محصول «%s» (ناموجود با تعداد مثبت)', 'storepilot-catalog-checker' ), $name ),
					sprintf( __( 'وضعیت محصول «ناموجود» است اما تعداد موجودی انبار %d عدد ثبت شده است.', 'storepilot-catalog-checker' ), (int) $qty ),
					__( 'در صورت موجود بودن کالا، وضعیت را به «موجود در انبار» تغییر دهید.', 'storepilot-catalog-checker' ),
					__( 'کالای موجود در انبار به اشتباه برای مشتریان ناموجود نمایش داده می‌شود.', 'storepilot-catalog-checker' ),
					$edit_url,
					'stock'
				);
			}
		} elseif ( ! in_array( $status, array( 'instock', 'outofstock', 'onbackorder' ), true ) ) {
			$issues[] = $this->make_issue(
				'catalog.invalid_stock_config',
				'warning',
				$product_id,
				sprintf( __( 'پیکربندی نامعتبر وضعیت انبار در «%s»', 'storepilot-catalog-checker' ), $name ),
				__( 'وضعیت موجودی این محصول مقدار استانداردی ندارد.', 'storepilot-catalog-checker' ),
				__( 'وضعیت انبار محصول را در تب «انبار» دوباره انتخاب و ذخیره کنید.', 'storepilot-catalog-checker' ),
				__( 'وضعیت انبار نامشخص ممکن است روی قابلیت خرید محصول اثر بگذارد.', 'storepilot-catalog-checker' ),
				$edit_url,
				'stock'
			);
		}

		return $issues;
	}

	/**
	 * Validate variations of a Variable WooCommerce product.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function evaluate_variations( \WC_Product_Variable $product, array $settings, string $edit_url ): array {
		$issues     = array();
		$product_id = $product->get_id();
		$name       = $product->get_name();
		$child_ids  = $product->get_children();

		if ( empty( $child_ids ) ) {
			$issues[] = $this->make_issue(
				'catalog.variable_no_variations',
				'critical',
				$product_id,
				sprintf( __( 'محصول متغیر «%s» هیچ متغیری ندارد', 'storepilot-catalog-checker' ), $name ),
				__( 'نوع محصول «متغیر» انتخاب شده اما هیچ تنوعی (مانند رنگ یا سایز) برای آن ساخته نشده است.', 'storepilot-catalog-checker' ),
				__( 'در تب «متغیرها» حداقل یک تنوع همراه با قیمت تعریف کنید.', 'storepilot-catalog-checker' ),
				__( 'محصول متغیر بدون تنوع توسط مشتریان قابل خرید نیست.', 'storepilot-catalog-checker' ),
				$edit_url,
				'variation'
			);
			return $issues;
		}

		$bad_price_count = 0;
		$bad_stock_count = 0;
		$missing_img     = 0;
		$missing_attr    = 0;

		foreach ( array_slice( $child_ids, 0, 100 ) as $var_id ) {
			$variation = wc_get_product( $var_id );
			if ( ! $variation instanceof \WC_Product_Variation ) {
				continue;
			}

			$reg = $variation->get_regular_price();
			if ( '' === (string) $reg || ! is_numeric( $reg ) || (float) $reg < 0 ) {
				++$bad_price_count;
			}

			if ( $variation->managing_stock() ) {
				$vqty = $variation->get_stock_quantity();
				if ( ( null !== $vqty && $vqty < 0 ) || ( 'instock' === $variation->get_stock_status() && null !== $vqty && $vqty <= 0 && ! $variation->backorders_allowed() ) ) {
					++$bad_stock_count;
				}
			}

			if ( ! empty( $settings['check_variation_image'] ) && 0 === absint( $variation->get_image_id() ) ) {
				++$missing_img;
			}

			$attrs = $variation->get_attributes();
			foreach ( $attrs as $val ) {
				if ( '' === trim( (string) $val ) ) {
					++$missing_attr;
					break;
				}
			}
		}

		if ( $bad_price_count > 0 ) {
			$issues[] = $this->make_issue(
				'catalog.variation_invalid_price',
				'critical',
				$product_id,
				sprintf( __( 'قیمت ناقص یا نامعتبر در %1$d تنوع محصول «%2$s»', 'storepilot-catalog-checker' ), $bad_price_count, $name ),
				sprintf( __( 'تعداد %d متغیر این محصول فاقد قیمت معتبر هستند و در صفحه محصول نمایش داده نمی‌شوند.', 'storepilot-catalog-checker' ), $bad_price_count ),
				__( 'در تب «متغیرها» قیمت تمام تنوع‌ها را بررسی و تکمیل کنید.', 'storepilot-catalog-checker' ),
				__( 'متغیرهای بدون قیمت باعث از دست رفتن انتخاب‌های خریدار می‌شوند.', 'storepilot-catalog-checker' ),
				$edit_url,
				'variation'
			);
		}

		if ( $bad_stock_count > 0 ) {
			$issues[] = $this->make_issue(
				'catalog.variation_invalid_stock',
				'warning',
				$product_id,
				sprintf( __( 'ناسازگاری موجودی در %1$d تنوع محصول «%2$s»', 'storepilot-catalog-checker' ), $bad_stock_count, $name ),
				__( 'برخی تنوع‌های این محصول موجودی منفی یا وضعیت ناسازگار دارند.', 'storepilot-catalog-checker' ),
				__( 'موجودی انبار تنوع‌های این محصول را بازبینی کنید.', 'storepilot-catalog-checker' ),
				__( 'موجودی اشتباه در تنوع‌ها باعث خطای سبد خرید می‌شود.', 'storepilot-catalog-checker' ),
				$edit_url,
				'variation'
			);
		}

		if ( $missing_img > 0 ) {
			$issues[] = $this->make_issue(
				'catalog.variation_missing_image',
				'warning',
				$product_id,
				sprintf( __( 'نبود تصویر در %1$d تنوع محصول «%2$s»', 'storepilot-catalog-checker' ), $missing_img, $name ),
				__( 'برخی تنوع‌های این محصول تصویر اختصاصی ندارند.', 'storepilot-catalog-checker' ),
				__( 'برای هر تنوع تصویر مرتبط بارگذاری کنید.', 'storepilot-catalog-checker' ),
				__( 'نمایش تصویر دقیق هر رنگ یا مدل نرخ تبدیل را افزایش می‌دهد.', 'storepilot-catalog-checker' ),
				$edit_url,
				'variation'
			);
		}

		if ( $missing_attr > 0 ) {
			$issues[] = $this->make_issue(
				'catalog.variation_missing_attribute',
				'warning',
				$product_id,
				sprintf( __( 'ویژگی انتخاب‌نشده در %1$d تنوع محصول «%2$s»', 'storepilot-catalog-checker' ), $missing_attr, $name ),
				__( 'یک یا چند تنوع مقدار ویژگی مشخصی (مثلاً رنگ یا سایز) ندارند.', 'storepilot-catalog-checker' ),
				__( 'مقدار ویژگی‌های هر تنوع را در تب «متغیرها» مشخص کنید.', 'storepilot-catalog-checker' ),
				__( 'تنوع‌های ناقص می‌توانند باعث ثبت سفارش بدون مشخصات دقیق شوند.', 'storepilot-catalog-checker' ),
				$edit_url,
				'variation'
			);
		}

		return $issues;
	}

	/**
	 * Detect duplicate SKUs efficiently using precomputed map or a single parameterized lookup.
	 *
	 * @param array<string, int> $sku_counts Precomputed map.
	 */
	private function is_sku_duplicated( string $sku, int $product_id, array $sku_counts ): bool {
		$norm = strtolower( trim( $sku ) );
		if ( isset( $sku_counts[ $norm ] ) ) {
			return $sku_counts[ $norm ] > 1;
		}

		global $wpdb;
		// Uses WooCommerce product lookup table when available (fast & HPOS-aligned), falling back to postmeta.
		$lookup_table = $wpdb->prefix . 'wc_product_meta_lookup';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$has_lookup = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $lookup_table ) ) === $lookup_table;

		if ( $has_lookup ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$count = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM {$lookup_table} WHERE sku = %s AND product_id != %d",
					$sku,
					$product_id
				)
			);
			return $count > 0;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$count = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(DISTINCT post_id) FROM {$wpdb->postmeta} WHERE meta_key = '_sku' AND meta_value = %s AND post_id != %d",
				$sku,
				$product_id
			)
		);
		return $count > 0;
	}

	/**
	 * Compute weighted Catalog Health Score (0–100) from catalog summary counters.
	 *
	 * Formula:
	 * Weighted defect ratio = sum(affected_ratio[category] * weight[category]) / sum(weights)
	 * Score = round(100 * (1 - clamp(weighted_defect_ratio, 0, 1)))
	 *
	 * @param array<string, int> $stats    Category counts and total_products.
	 * @param array<string, int> $weights  Rule weights.
	 */
	public static function compute_catalog_health_score( array $stats, array $weights ): int {
		$total = max( 0, absint( $stats['total_products'] ?? 0 ) );
		if ( 0 === $total ) {
			return 100;
		}

		$weight_sum   = 0.0;
		$weighted_bad = 0.0;

		foreach ( $weights as $category => $weight ) {
			$w = max( 0, (int) $weight );
			if ( 0 === $w ) {
				continue;
			}
			$count        = min( $total, absint( $stats[ $category ] ?? 0 ) );
			$ratio        = $count / $total;
			$weight_sum   += $w;
			$weighted_bad += $ratio * $w;
		}

		if ( $weight_sum <= 0 ) {
			return 100;
		}

		$defect_ratio = min( 1.0, max( 0.0, $weighted_bad / $weight_sum ) );
		return (int) max( 0, min( 100, round( 100 * ( 1.0 - $defect_ratio ) ) ) );
	}

	/**
	 * @return array<string, mixed>
	 */
	private function make_issue(
		string $event_key,
		string $severity,
		int $product_id,
		string $title,
		string $message,
		string $recommended_action,
		string $why_it_matters,
		string $action_url,
		string $score_category
	): array {
		$dedupe_slug = str_replace( '.', '_', $event_key );
		return array(
			'event'              => $event_key,
			'source'             => 'catalog_checker',
			'severity'           => $severity,
			'object_type'        => 'product',
			'object_id'          => $product_id,
			'title'              => $title,
			'message'            => $message,
			'recommended_action' => $recommended_action,
			'action_url'         => $action_url,
			'dedupe_key'         => sprintf( '%s_product_%d', $dedupe_slug, $product_id ),
			'metadata'           => array(
				'why_it_matters' => $why_it_matters,
				'score_category' => $score_category,
			),
		);
	}
}
