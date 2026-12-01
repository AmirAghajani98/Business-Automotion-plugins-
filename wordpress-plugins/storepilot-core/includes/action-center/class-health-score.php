<?php
/**
 * Store Operational Health Score Calculator.
 *
 * Computes an indicative 0-100 operational score by subtracting weighted penalties
 * for active deduplicated issues (Critical: 10, Warning: 4, Information: 1 by default).
 *
 * @package StorePilot\Core\ActionCenter
 */

declare(strict_types=1);

namespace StorePilot\Core\ActionCenter;

use StorePilot\Core\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Health_Score {

	private Issue_Repository $repository;

	public function __construct( Issue_Repository $repository ) {
		$this->repository = $repository;
	}

	/**
	 * Return active severity weights (configurable in Core settings and filterable).
	 *
	 * @return array{critical: int, warning: int, info: int}
	 */
	public function get_weights(): array {
		$settings = Settings::get_all();
		$weights  = array(
			'critical' => max( 0, min( 50, absint( $settings['ac_weight_critical'] ?? 10 ) ) ),
			'warning'  => max( 0, min( 50, absint( $settings['ac_weight_warning'] ?? 4 ) ) ),
			'info'     => max( 0, min( 50, absint( $settings['ac_weight_info'] ?? 1 ) ) ),
		);

		/**
		 * Allow internal customization of Store Health Score severity weights.
		 *
		 * @param array{critical: int, warning: int, info: int} $weights Severity penalty weights.
		 */
		$filtered = (array) apply_filters( 'storepilot_health_score_weights', $weights );

		return array(
			'critical' => max( 0, absint( $filtered['critical'] ?? 10 ) ),
			'warning'  => max( 0, absint( $filtered['warning'] ?? 4 ) ),
			'info'     => max( 0, absint( $filtered['info'] ?? 1 ) ),
		);
	}

	/**
	 * Calculate operational store health score strictly clamped between 0 and 100.
	 *
	 * @param array<string, int>|null $stats Optional pre-fetched overview stats.
	 * @return array{score: int, label: string, tone: string, penalty: int, weights: array{critical: int, warning: int, info: int}}
	 */
	public function calculate( ?array $stats = null ): array {
		$stats   = $stats ?? $this->repository->get_overview_stats();
		$weights = $this->get_weights();

		$penalty = ( absint( $stats['critical'] ?? 0 ) * $weights['critical'] )
			+ ( absint( $stats['warning'] ?? 0 ) * $weights['warning'] )
			+ ( absint( $stats['info'] ?? 0 ) * $weights['info'] );

		$score = max( 0, min( 100, 100 - $penalty ) );

		if ( $score >= 85 ) {
			$label = __( 'عالی — فروشگاه در وضعیت سالم قرار دارد', 'storepilot-core' );
			$tone  = 'success';
		} elseif ( $score >= 60 ) {
			$label = __( 'نیازمند توجه — چند مورد قابل بهبود وجود دارد', 'storepilot-core' );
			$tone  = 'warning';
		} else {
			$label = __( 'نیازمند رسیدگی فوری — مشکلات مهمی شناسایی شده‌اند', 'storepilot-core' );
			$tone  = 'error';
		}

		return array(
			'score'   => $score,
			'label'   => $label,
			'tone'    => $tone,
			'penalty' => $penalty,
			'weights' => $weights,
		);
	}
}
