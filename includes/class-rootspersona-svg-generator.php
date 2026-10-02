<?php
if ( ! defined( 'ABSPATH' ) ) exit;
/**
 * Class Rootspersona_SVG_Generator
 * Generates SVG family tree from a person ID using recursive top-down traversal.
 * Algorithm based on FamiPress: root person -> spouses -> children (recursively)
 * Only builds descendants tree (not ancestors) for better performance and clarity.
 *
 * ✅ FIXED: Parent-child lines no longer go to spouses
 * ✅ IMPROVED: Professional-style connections with central hub points
 */
class Rootspersona_SVG_Generator {
	private $batch_id;
	private $options;
	private $persons_cache = [];
	private $families_cache = [];

	public function __construct( $batch_id, $options = [] ) {
		$this->batch_id = $batch_id;
		// Получить настройки из базы данных
		$saved_settings = get_option( 'rootspersona_svg_settings', [] );
		// Объединить настройки: сначала дефолтные, потом сохраненные, потом переданные
		$defaults = [
			'include_photos'      => true,
			'orientation'         => 'vertical',
			'max_nodes'           => 500,
			'max_depth'           => 10,
			'node_width'          => 200,
			'node_height'         => 100,
			'generation_spacing'  => 200,
			'sibling_spacing'     => 50,
			'spouse_spacing'      => 50, // Отступ между супругами
			'male_color'          => '#92DDF9',
			'female_color'        => '#FBD27A',
			'font_family'         => 'Tahoma',
			'font_size'           => 11,
			'title_font_size'     => 37,
			'line_color'          => '#000000',
			'line_width'          => 1,
		];
		$this->options = wp_parse_args( $options, wp_parse_args( $saved_settings, $defaults ) );
	}

	public function generate_svg( $person_id ) {
		$cache_key = 'rootspersona_svg_' . md5( $this->batch_id . '|' . $person_id . '|' . serialize( $this->options ) );
		$svg = get_transient( $cache_key );
		if ( $svg !== false ) {
			return $svg;
		}

		// Build tree using recursive FamiPress algorithm
		$tree_data = $this->build_tree_recursively( $person_id );
		if ( empty( $tree_data ) || empty( $tree_data['nodes'] ) ) {
			return '<svg viewBox="0 0 400 100" xmlns="http://www.w3.org/2000/svg"><text x="20" y="50" font-size="16">No data found</text></svg>';
		}

		$svg = $this->render_svg( $tree_data );
		set_transient( $cache_key, $svg, DAY_IN_SECONDS );
		return $svg;
	}

	/**
	 * Build tree recursively using FamiPress algorithm (top-down approach)
	 * Only builds descendants tree, not ancestors
	 *
	 * @param int $person_id Root person ID
	 * @param int $level Current generation level (0 = root)
	 * @param array $visited Visited person IDs to prevent cycles
	 * @param array $nodes Output array for nodes
	 * @param array $edges Output array for edges
	 * @return void
	 */
	private function build_tree_recursively( $person_id, $level = 0, &$visited = [], &$nodes = [], &$edges = [] ) {
		// Initialize arrays if first call
		if ( empty( $visited ) ) {
			$visited = [];
			$nodes = [];
			$edges = [];
		}

		// Check limits
		if ( count( $nodes ) >= $this->options['max_nodes'] || $level > $this->options['max_depth'] ) {
			return;
		}

		// Prevent cycles and duplicate processing
		if ( isset( $visited[ $person_id ] ) ) {
			return;
		}
		$visited[ $person_id ] = true;

		// Get person data
		$person = $this->get_person_cached( $person_id );
		if ( ! $person || ! isset( $person->id ) || $person->id == '0' ) {
			return;
		}

		// Add person to nodes
		$nodes[ $person_id ] = [
			'id'          => $person_id,
			'name'        => $this->format_name( $person ),
			'birth'       => $this->get_birth_date( $person ),
			'death'       => $this->get_death_date( $person ),
			'sex'         => $this->get_gender( $person ),
			'permalink'   => $this->get_permalink( $person ),
			'photo_url'   => $this->get_photo_url( $person_id ),
			'level'       => $level,
		];

		// Get marriages (spouses)
		$marriages = $this->get_marriages_for_person( $person );
		if ( ! empty( $marriages ) ) {
			foreach ( $marriages as $marriage ) {
				$fam_id = $marriage['fams'] ?? null;
				if ( ! $fam_id ) {
					continue;
				}

				// Get spouse ID
				$spouse_id = $marriage['associated_person_id'] ?? null;
				if ( $spouse_id && ! isset( $visited[ $spouse_id ] ) ) {
					// Add spouse edge
					$edges[] = [
						'from' => $person_id,
						'to' => $spouse_id,
						'type' => 'spouse',
						'family_id' => $fam_id,
					];

					// Add spouse to nodes (same level as current person)
					$spouse = $this->get_person_cached( $spouse_id );
					if ( $spouse && isset( $spouse->id ) && $spouse->id != '0' ) {
						$nodes[ $spouse_id ] = [
							'id'          => $spouse_id,
							'name'        => $this->format_name( $spouse ),
							'birth'       => $this->get_birth_date( $spouse ),
							'death'       => $this->get_death_date( $spouse ),
							'sex'         => $this->get_gender( $spouse ),
							'permalink'   => $this->get_permalink( $spouse ),
							'photo_url'   => $this->get_photo_url( $spouse_id ),
							'level'       => $level,
						];
						$visited[ $spouse_id ] = true;
					}

					// Get children from this marriage
					$children = $this->get_children_for_family( $fam_id );
					if ( ! empty( $children ) ) {
						// Determine parent IDs based on gender (like FamiPress)
						$person_gender = $this->get_gender( $person );
						$spouse_gender = $spouse ? $this->get_gender( $spouse ) : 'U';

						// Determine father and mother IDs
						if ( $person_gender === 'M' ) {
							$father_id = $person_id;
							$mother_id = $spouse_id;
						} elseif ( $spouse_gender === 'M' ) {
							$father_id = $spouse_id;
							$mother_id = $person_id;
						} else {
							// If gender unknown, use person as father and spouse as mother
							$father_id = $person_id;
							$mother_id = $spouse_id;
						}

						foreach ( $children as $child_id ) {
							if ( ! isset( $visited[ $child_id ] ) ) {
								// Add parent-child edge (from father to child)
								$edges[] = [
									'from' => $father_id,
									'to' => $child_id,
									'type' => 'parent-child',
									'family_id' => $fam_id,
								];
								// Also add edge from mother to child
								$edges[] = [
									'from' => $mother_id,
									'to' => $child_id,
									'type' => 'parent-child',
									'family_id' => $fam_id,
								];

								// Recursively process child
								$this->build_tree_recursively( $child_id, $level + 1, $visited, $nodes, $edges );
							}
						}
					}
				} else {
					// No spouse, but may have children from this family
					$children = $this->get_children_for_family( $fam_id );
					if ( ! empty( $children ) ) {
						foreach ( $children as $child_id ) {
							if ( ! isset( $visited[ $child_id ] ) ) {
								// Add parent-child edge
								$edges[] = [
									'from' => $person_id,
									'to' => $child_id,
									'type' => 'parent-child',
									'family_id' => $fam_id,
								];

								// Recursively process child
								$this->build_tree_recursively( $child_id, $level + 1, $visited, $nodes, $edges );
							}
						}
					}
				}
			}
		}

		// Return structure for first call
		if ( $level === 0 ) {
			return compact( 'nodes', 'edges' );
		}
	}

	private function get_person_cached( $id ) {
		if ( isset( $this->persons_cache[ $id ] ) ) return $this->persons_cache[ $id ];
		// Use DAO to get person from MySQL database
		$person = Rootspersona_Dao_Factory::get_rp_persona_dao()->get_persona( $id, $this->batch_id );
		if ( $person ) {
			$this->persons_cache[ $id ] = $person;
		}
		return $person;
	}

	private function get_family_cached( $id ) {
		if ( isset( $this->families_cache[ $id ] ) ) return $this->families_cache[ $id ];
		$sql = 'SELECT * FROM rootspersona_fam WHERE id = ? AND batch_id = ?';
		$sql_query = new Rootspersona_Sql_Query( $sql );
		$sql_query->set( $id );
		$sql_query->set_number( $this->batch_id );
		$rows = Rootspersona_Query_Executor::execute( $sql_query );
		if ( $rows && is_array( $rows ) && count( $rows ) > 0 ) {
			$family = new Rootspersona_Fam();
			$row = $rows[0];
			$family->id = $row['id'];
			$family->batch_id = $row['batch_id'];
			$family->restriction_notice = $row['restriction_notice'] ?? null;
			$family->spouse1 = $row['spouse1'] ?? null;
			$family->indi_batch_id1 = $row['indi_batch_id_1'] ?? null;
			$family->spouse2 = $row['spouse2'] ?? null;
			$family->indi_batch_id2 = $row['indi_batch_id_2'] ?? null;
			$family->auto_rec_id = $row['auto_rec_id'] ?? null;
			$family->ged_change_date = $row['ged_change_date'] ?? null;
			$family->update_datetime = $row['update_datetime'] ?? null;
			$this->families_cache[ $id ] = $family;
			return $family;
		}
		return null;
	}

	private function get_marriages_for_person( $person ) {
		if ( ! $person || ! isset( $person->id ) ) return [];
		$marriages = Rootspersona_Dao_Factory::get_rp_persona_dao()->get_marriages( $person );
		return $marriages ? $marriages : [];
	}

	private function get_children_for_family( $fam_id ) {
		if ( ! $fam_id ) return [];
		$children = Rootspersona_Dao_Factory::get_rp_persona_dao()->get_children( $fam_id, $this->batch_id );
		return $children ? $children : [];
	}

	private function get_permalink( $person ) {
		if ( ! $person || ! isset( $person->page ) || empty( $person->page ) ) {
			return '';
		}
		return get_permalink( $person->page );
	}

	private function format_name( $person ) {
		if ( ! $person || ! isset( $person->full_name ) ) {
			return '';
		}
		$name = trim( (string) $person->full_name );
		return $name;
	}

	private function get_birth_date( $person ) {
		if ( ! $person || ! isset( $person->birth_date ) ) {
			return '';
		}
		return trim( (string) $person->birth_date );
	}

	private function get_death_date( $person ) {
		if ( ! $person || ! isset( $person->death_date ) ) {
			return '';
		}
		return trim( (string) $person->death_date );
	}

	private function get_gender( $person ) {
		if ( ! $person || ! isset( $person->gender ) ) {
			return 'U';
		}
		$gender = strtoupper( trim( (string) $person->gender ) );
		if ( in_array( $gender, [ 'M', 'MALE' ] ) ) return 'M';
		if ( in_array( $gender, [ 'F', 'FEMALE' ] ) ) return 'F';
		return 'U';
	}

	private function get_photo_url( $person_id ) {
		if ( ! $this->options['include_photos'] ) return null;

		$person = $this->get_person_cached( $person_id );
		if ( ! $person || ! isset( $person->page ) || empty( $person->page ) ) {
			return null;
		}

		// Try to get photo from post meta
		$picfiles = get_post_meta( $person->page, 'picfiles', true );
		if ( $picfiles && is_array( $picfiles ) && ! empty( $picfiles[0] ) ) {
			$attachment_id = $picfiles[0];
			$url = wp_get_attachment_image_url( $attachment_id, 'thumbnail' );
			if ( $url ) {
				return $url;
			}
		}

		// Alternative: check for _roots_image_0 meta
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- single lookup for attachment meta by post/page id.
		$attachment_id = $wpdb->get_var( $wpdb->prepare(
			"SELECT meta_value FROM {$wpdb->postmeta}
			WHERE post_id = %d AND meta_key = %s
			LIMIT 1",
			$person->page,
			'_roots_image_0'
		) );
		if ( $attachment_id ) {
			$url = wp_get_attachment_image_url( $attachment_id, 'thumbnail' );
			if ( $url ) {
				return $url;
			}
		}
		return null;
	}

	private function render_svg( $data ) {
		$nodes = $data['nodes'];
		$edges = $data['edges'];

		if ( empty( $nodes ) ) {
			return '<svg viewBox="0 0 400 100" xmlns="http://www.w3.org/2000/svg"><text x="20" y="50" font-size="16">No data</text></svg>';
		}

		// Получить настройки из опций
		$node_width = (int) $this->options['node_width'];
		$node_height = (int) $this->options['node_height'];
		$generation_spacing = (int) $this->options['generation_spacing'];
		$sibling_spacing = (int) $this->options['sibling_spacing'];
		$spouse_spacing = (int) $this->options['spouse_spacing'];
		$orientation = $this->options['orientation'];
		$start_x = 100;
		$start_y = 100;
		$indent_per_generation = 50; // Отступ для каждого поколения

		// Если горизонтальная ориентация, поменять местами координаты
		$is_horizontal = ( $orientation === 'horizontal' );

		// Рассчитать уровни поколений
		$id_to_level = [];
		$start_id = key( $nodes );
		$id_to_level[ $start_id ] = 0;
		$queue = [ $start_id ];
		while ( ! empty( $queue ) ) {
			$id = array_shift( $queue );
			$level = $id_to_level[ $id ];
			foreach ( $edges as $e ) {
				if ( $e['type'] === 'parent-child' ) {
					if ( $e['from'] === $id && ! isset( $id_to_level[ $e['to'] ] ) ) {
						// Ребенок
						$id_to_level[ $e['to'] ] = $level + 1;
						$queue[] = $e['to'];
					} elseif ( $e['to'] === $id && ! isset( $id_to_level[ $e['from'] ] ) ) {
						// Родитель
						$id_to_level[ $e['from'] ] = $level - 1;
						$queue[] = $e['from'];
					}
				} elseif ( $e['type'] === 'spouse' ) {
					if ( $e['from'] === $id && ! isset( $id_to_level[ $e['to'] ] ) ) {
						$id_to_level[ $e['to'] ] = $level;
						$queue[] = $e['to'];
					} elseif ( $e['to'] === $id && ! isset( $id_to_level[ $e['from'] ] ) ) {
						$id_to_level[ $e['from'] ] = $level;
						$queue[] = $e['from'];
					}
				}
			}
		}

		// Сгруппировать по поколениям
		$generations = [];
		foreach ( $nodes as $id => $node ) {
			$level = $id_to_level[ $id ] ?? 0;
			if ( ! isset( $generations[ $level ] ) ) {
				$generations[ $level ] = [];
			}
			$generations[ $level ][ $id ] = $node;
		}
		ksort( $generations );

		// Определить минимальный и максимальный уровни
		$min_level = min( array_keys( $generations ) );
		$max_level = max( array_keys( $generations ) );

		// Рассчитать позиции для каждого узла
		$node_positions = [];
		$generation_y_positions = [];
		$generation_bounds = []; // Для хранения границ каждого поколения (для фонов)

		// Инвертировать уровни: корень (level 0) должен быть внизу, потомки вверху
		// Для этого используем обратный порядок: max_level - level
		$total_levels = $max_level - $min_level + 1;

		// Сначала обрабатываем самое старшее поколение (самый низкий уровень = корень внизу)
		foreach ( $generations as $level => $generation_nodes ) {
			// Инвертировать уровень: корень (0) -> внизу (max), потомки -> вверху
			$inverted_level = $max_level - $level;

			// Рассчитать координату для этого поколения (Y для вертикального, X для горизонтального)
			if ( $is_horizontal ) {
				$x = $start_x + $inverted_level * $generation_spacing;
				$generation_y_positions[$level] = $x; // В горизонтальном режиме это X координата
			} else {
				// В вертикальной ориентации: корень внизу (большой Y), потомки вверху (меньший Y)
				$y = $start_y + $inverted_level * $generation_spacing;
				$generation_y_positions[$level] = $y;
			}

			// Разделить узлы на потомков (те, у кого есть родители в дереве) и супругов
			$descendants = []; // Потомки (дети предыдущего поколения)
			$spouses = []; // Супруги потомков
			$used_ids = [];

			// Сначала найти всех потомков (детей предыдущего поколения)
			foreach ( $generation_nodes as $id => $node ) {
				$is_descendant = false;
				foreach ( $edges as $edge ) {
					if ( $edge['type'] === 'parent-child' && $edge['to'] === $id ) {
						// Этот узел - ребенок кого-то из предыдущего поколения
						$is_descendant = true;
						break;
					}
				}
				if ( $is_descendant ) {
					$descendants[$id] = $node;
				} elseif ( $level === $min_level ) {
					// Если это корневой уровень, все узлы считаются потомками
					$descendants[$id] = $node;
				}
			}

			// Теперь найти супругов потомков среди оставшихся узлов
			foreach ( $generation_nodes as $id => $node ) {
				if ( isset( $descendants[$id] ) ) {
					continue; // Уже в потомках
				}
				// Проверить, является ли этот узел супругом потомка
				$is_spouse = false;
				foreach ( $edges as $edge ) {
					if ( $edge['type'] === 'spouse' ) {
						if ( ( $edge['from'] === $id && isset( $descendants[$edge['to']] ) ) ||
						     ( $edge['to'] === $id && isset( $descendants[$edge['from']] ) ) ) {
							$is_spouse = true;
							break;
						}
					}
				}
				if ( $is_spouse ) {
					$spouses[$id] = $node;
				} else {
					// Если не потомок и не супруг потомка, все равно добавить как супруга
					// (может быть супругом кого-то другого в этом поколении)
					$spouses[$id] = $node;
				}
			}

			// Сначала разместить потомков по центру
			$descendant_groups = [];
			foreach ( $descendants as $id => $node ) {
				if ( isset( $used_ids[$id] ) ) continue;

				// Найти супруга среди потомков
				$spouse_id = null;
				foreach ( $edges as $edge ) {
					if ( $edge['type'] === 'spouse' ) {
						if ( $edge['from'] === $id && isset( $descendants[$edge['to']] ) ) {
							$spouse_id = $edge['to'];
							break;
						} elseif ( $edge['to'] === $id && isset( $descendants[$edge['from']] ) ) {
							$spouse_id = $edge['from'];
							break;
						}
					}
				}

				if ( $spouse_id && !isset( $used_ids[$spouse_id] ) ) {
					$descendant_groups[] = [$id, $spouse_id];
					$used_ids[$id] = true;
					$used_ids[$spouse_id] = true;
				} else {
					$descendant_groups[] = [$id];
					$used_ids[$id] = true;
				}
			}

			// Рассчитать общую ширину потомков
			$descendants_width = 0;
			foreach ( $descendant_groups as $group ) {
				if ( count( $group ) === 2 ) {
					$descendants_width += $node_width + $spouse_spacing + $node_width;
				} else {
					$descendants_width += $node_width;
				}
				$descendants_width += $sibling_spacing;
			}
			if ( count( $descendant_groups ) > 0 ) {
				$descendants_width -= $sibling_spacing;
			}

			// Начать размещение потомков с центра
			if ( $is_horizontal ) {
				$generation_x = $x;
				$current_y = $start_y;
			} else {
				$generation_y = $y;
				// Центрировать потомков
				$current_x = $start_x - $descendants_width / 2;
			}

			// Разместить потомков
			foreach ( $descendant_groups as $group ) {
				$group_width = ( count( $group ) === 2 ) ? ($node_width + $spouse_spacing + $node_width) : $node_width;

				if ( count( $group ) === 2 ) {
					$id1 = $group[0];
					$id2 = $group[1];
					$node1 = $descendants[$id1];
					$node2 = $descendants[$id2];

					if ( $node1['sex'] === 'M' ) {
						$husband_id = $id1;
						$wife_id = $id2;
					} else {
						$husband_id = $id2;
						$wife_id = $id1;
					}

					if ( $is_horizontal ) {
						$node_positions[$husband_id] = [
							'x' => $generation_x,
							'y' => $current_y,
							'width' => $node_width,
							'height' => $node_height
						];
						$node_positions[$wife_id] = [
							'x' => $generation_x,
							'y' => $current_y + $spouse_spacing,
							'width' => $node_width,
							'height' => $node_height
						];
						$current_y += $spouse_spacing + $node_height + $sibling_spacing;
					} else {
						$node_positions[$husband_id] = [
							'x' => $current_x,
							'y' => $generation_y,
							'width' => $node_width,
							'height' => $node_height
						];
						$node_positions[$wife_id] = [
							'x' => $current_x + $node_width + $spouse_spacing,
							'y' => $generation_y,
							'width' => $node_width,
							'height' => $node_height
						];
						$current_x += $group_width + $sibling_spacing;
					}
				} else {
					$single_id = $group[0];
					if ( $is_horizontal ) {
						$node_positions[$single_id] = [
							'x' => $generation_x,
							'y' => $current_y,
							'width' => $node_width,
							'height' => $node_height
						];
						$current_y += $node_height + $sibling_spacing;
					} else {
						$node_positions[$single_id] = [
							'x' => $current_x,
							'y' => $generation_y,
							'width' => $node_width,
							'height' => $node_height
						];
						$current_x += $group_width + $sibling_spacing;
					}
				}
			}

			// Теперь добавить супругов к потомкам (только тех, кто еще не размещен)
			foreach ( $spouses as $spouse_id => $spouse_node ) {
				// Проверить, не размещен ли уже этот супруг
				if ( isset( $node_positions[$spouse_id] ) ) {
					continue;
				}

				// Найти потомка, к которому относится этот супруг
				$descendant_id = null;
				foreach ( $edges as $edge ) {
					if ( $edge['type'] === 'spouse' ) {
						if ( $edge['from'] === $spouse_id && isset( $descendants[$edge['to']] ) ) {
							$descendant_id = $edge['to'];
							break;
						} elseif ( $edge['to'] === $spouse_id && isset( $descendants[$edge['from']] ) ) {
							$descendant_id = $edge['from'];
							break;
						}
					}
				}

				if ( $descendant_id && isset( $node_positions[$descendant_id] ) ) {
					$descendant_pos = $node_positions[$descendant_id];
					$descendant_node = $descendants[$descendant_id];

					// Проверить, не имеет ли потомок уже супруга среди потомков
					$has_spouse_in_descendants = false;
					foreach ( $edges as $edge ) {
						if ( $edge['type'] === 'spouse' ) {
							if ( ( $edge['from'] === $descendant_id && isset( $descendants[$edge['to']] ) ) ||
							     ( $edge['to'] === $descendant_id && isset( $descendants[$edge['from']] ) ) ) {
								$has_spouse_in_descendants = true;
								break;
							}
						}
					}

					// Если потомок уже имеет супруга среди потомков, пропустить
					if ( $has_spouse_in_descendants ) {
						continue;
					}

					// Определить, где разместить супруга (слева или справа от потомка)
					if ( $is_horizontal ) {
						// В горизонтальной ориентации супруг размещается рядом по Y
						if ( $descendant_node['sex'] === 'M' ) {
							// Муж уже размещен, жена справа
							$node_positions[$spouse_id] = [
								'x' => $descendant_pos['x'] + $node_width + $spouse_spacing,
								'y' => $descendant_pos['y'],
								'width' => $node_width,
								'height' => $node_height
							];
						} else {
							// Жена уже размещена, муж слева
							$node_positions[$spouse_id] = [
								'x' => $descendant_pos['x'] - $node_width - $spouse_spacing,
								'y' => $descendant_pos['y'],
								'width' => $node_width,
								'height' => $node_height
							];
						}
					} else {
						// В вертикальной ориентации супруг размещается рядом по X
						if ( $descendant_node['sex'] === 'M' ) {
							// Муж уже размещен, жена справа
							$node_positions[$spouse_id] = [
								'x' => $descendant_pos['x'] + $node_width + $spouse_spacing,
								'y' => $descendant_pos['y'],
								'width' => $node_width,
								'height' => $node_height
							];
						} else {
							// Жена уже размещена, муж слева
							$node_positions[$spouse_id] = [
								'x' => $descendant_pos['x'] - $node_width - $spouse_spacing,
								'y' => $descendant_pos['y'],
								'width' => $node_width,
								'height' => $node_height
							];
						}
					}
				}
			}

			// Сохранить границы поколения для фоновых прямоугольников
			if ( ! empty( $node_positions ) ) {
				$gen_min_x = PHP_INT_MAX;
				$gen_max_x = 0;
				$gen_min_y = PHP_INT_MAX;
				$gen_max_y = 0;

				foreach ( $generation_nodes as $id => $node ) {
					if ( isset( $node_positions[$id] ) ) {
						$pos = $node_positions[$id];
						$gen_min_x = min( $gen_min_x, $pos['x'] );
						$gen_max_x = max( $gen_max_x, $pos['x'] + $pos['width'] );
						$gen_min_y = min( $gen_min_y, $pos['y'] );
						$gen_max_y = max( $gen_max_y, $pos['y'] + $pos['height'] );
					}
				}

				if ( $gen_min_x !== PHP_INT_MAX ) {
					$generation_bounds[$level] = [
						'min_x' => $gen_min_x - 10,
						'max_x' => $gen_max_x + 10,
						'min_y' => $gen_min_y - 10,
						'max_y' => $gen_max_y + 10
					];
				}
			}
		}

		// Отцентрировать все поколения относительно самого широкого
		if ( ! $is_horizontal ) {
			// Найти максимальную ширину всех поколений
			$max_generation_width = 0;
			foreach ( $generation_bounds as $bounds ) {
				$width = $bounds['max_x'] - $bounds['min_x'];
				$max_generation_width = max( $max_generation_width, $width );
			}

			// Отцентрировать каждое поколение
			foreach ( $generations as $level => $generation_nodes ) {
				if ( ! isset( $generation_bounds[$level] ) ) continue;

				$bounds = $generation_bounds[$level];
				$gen_width = $bounds['max_x'] - $bounds['min_x'];
				$gen_center = ( $bounds['min_x'] + $bounds['max_x'] ) / 2;
				$target_center = $start_x + $max_generation_width / 2;
				$offset_x = $target_center - $gen_center;

				foreach ( $generation_nodes as $id => $node ) {
					if ( isset( $node_positions[$id] ) ) {
						$node_positions[$id]['x'] += $offset_x;
					}
				}

				// Обновить границы
				$generation_bounds[$level]['min_x'] += $offset_x;
				$generation_bounds[$level]['max_x'] += $offset_x;
			}
		}

		// Рассчитать общие размеры SVG
		$max_x = 0;
		$max_y = 0;
		foreach ( $node_positions as $pos ) {
			$max_x = max( $max_x, $pos['x'] + $pos['width'] );
			$max_y = max( $max_y, $pos['y'] + $pos['height'] );
		}
		$svg_width = $max_x + $start_x;
		$svg_height = $max_y + $start_y;

		// Создать SVG DOM
		$dom = new DOMDocument( '1.0', 'UTF-8' );
		$dom->formatOutput = true;

		$svg = $dom->createElementNS( 'http://www.w3.org/2000/svg', 'svg' );
		$svg->setAttribute( 'xmlns', 'http://www.w3.org/2000/svg' );
		$svg->setAttribute( 'xmlns:xlink', 'http://www.w3.org/1999/xlink' );
		$svg->setAttribute( 'version', '1.0' );
		$svg->setAttribute( 'viewBox', "0 0 {$svg_width} {$svg_height}" );
		$svg->setAttribute( 'width', '100%' );
		$svg->setAttribute( 'height', '100%' );
		$svg->setAttribute( 'class', 'rootspersona-svg-tree' );
		$svg->setAttribute( 'data-orientation', $is_horizontal ? 'horizontal' : 'vertical' );
		$dom->appendChild( $svg );

		// Добавить заголовок как в примере
		$title = $dom->createElementNS( 'http://www.w3.org/2000/svg', 'text' );
		$title->setAttribute( 'x', round( $svg_width / 2 ) );
		$title->setAttribute( 'y', 40 );
		$title->setAttribute( 'text-anchor', 'middle' );

		$title_font_size = isset( $this->options['title_font_size'] ) ? (int) $this->options['title_font_size'] : 37;
		$font_family = isset( $this->options['font_family'] ) ? esc_attr( $this->options['font_family'] ) : 'Tahoma';
		$title->setAttribute( 'style', 'font-size:' . $title_font_size . 'px;font-family:' . $font_family . ';fill:#000000;' );
		$title->textContent = 'Родословное Древо';
		$svg->appendChild( $title );

		// Основная группа
		$main_g = $dom->createElementNS( 'http://www.w3.org/2000/svg', 'g' );
		$main_g->setAttribute( 'transform', 'translate(0,56)' );
		$svg->appendChild( $main_g );

		// Фоновые прямоугольники для поколений (самый нижний слой)
		$backgrounds_g = $dom->createElementNS( 'http://www.w3.org/2000/svg', 'g' );
		$backgrounds_g->setAttribute( 'id', 'rp-tree-backgrounds' );
		$main_g->appendChild( $backgrounds_g );

		// Чередующиеся цвета для поколений
		$bg_colors = ['#F5F5F5', '#FFFFFF']; // Светло-серый и белый
		foreach ( $generation_bounds as $level => $bounds ) {
			$color_index = ( $level - $min_level ) % 2;
			$bg_color = $bg_colors[$color_index];

			$bg_rect = $dom->createElementNS( 'http://www.w3.org/2000/svg', 'rect' );
			$bg_rect->setAttribute( 'x', $bounds['min_x'] );
			$bg_rect->setAttribute( 'y', $bounds['min_y'] );
			$bg_rect->setAttribute( 'width', $bounds['max_x'] - $bounds['min_x'] );
			$bg_rect->setAttribute( 'height', $bounds['max_y'] - $bounds['min_y'] );
			$bg_rect->setAttribute( 'style', 'fill:' . $bg_color . ';stroke:none;opacity:0.5' );
			$bg_rect->setAttribute( 'class', 'rp-generation-background' );
			$backgrounds_g->appendChild( $bg_rect );
		}

		// Сначала нарисовать линии связей
		$lines_g = $dom->createElementNS( 'http://www.w3.org/2000/svg', 'g' );
		$lines_g->setAttribute( 'id', 'rp-tree-lines' );
		$main_g->appendChild( $lines_g );

		// Нарисовать связи "супруги"
		$line_color = isset( $this->options['line_color'] ) ? esc_attr( $this->options['line_color'] ) : '#000000';
		$line_width = isset( $this->options['line_width'] ) ? (int) $this->options['line_width'] : 1;

		foreach ( $edges as $edge ) {
			if ( $edge['type'] === 'spouse' && isset( $node_positions[$edge['from']], $node_positions[$edge['to']] ) ) {
				$from = $node_positions[$edge['from']];
				$to = $node_positions[$edge['to']];

				$line = $dom->createElementNS( 'http://www.w3.org/2000/svg', 'line' );

				if ( $is_horizontal ) {
					// Вертикальная линия между супругами в горизонтальной ориентации
					$line->setAttribute( 'x1', $from['x'] + $node_width / 2 );
					$line->setAttribute( 'y1', $from['y'] + $node_height );
					$line->setAttribute( 'x2', $to['x'] + $node_width / 2 );
					$line->setAttribute( 'y2', $to['y'] );
				} else {
					// Горизонтальная линия между супругами в вертикальной ориентации
					$line->setAttribute( 'x1', $from['x'] + $node_width );
					$line->setAttribute( 'y1', $from['y'] + $node_height / 2 );
					$line->setAttribute( 'x2', $to['x'] );
					$line->setAttribute( 'y2', $to['y'] + $node_height / 2 );
				}

				$line->setAttribute( 'style', 'stroke:' . $line_color . ';stroke-width:' . $line_width );
				$line->setAttribute( 'class', 'rp-tree-line rp-spouse-line' );
				$lines_g->appendChild( $line );
			}
		}

		// 🔥🔥🔥 НОВОЕ: ПРОФЕССИОНАЛЬНЫЕ ЛИНИИ РОДИТЕЛЬ-РЕБЕНОК 🔥🔥🔥
		// Сгруппировать детей по родительским парам, но фильтровать СТРОГО: только прямые потомки
		$children_by_couple = [];

		foreach ( $edges as $edge ) {
			if ( $edge['type'] !== 'parent-child' ) continue;

			$parent_id = $edge['from'];
			$child_id = $edge['to'];

			// Пропустить, если ребёнок — супруг одного из родителей
			$is_spouse_of_parent = false;
			foreach ( $edges as $e ) {
				if ( $e['type'] === 'spouse' && (
					( $e['from'] === $child_id && $e['to'] === $parent_id ) ||
					( $e['to'] === $child_id && $e['from'] === $parent_id )
				) ) {
					$is_spouse_of_parent = true;
					break;
				}
			}
			if ( $is_spouse_of_parent ) continue;

			// Найти супруга родителя (если есть)
			$spouse_id = null;
			foreach ( $edges as $e ) {
				if ( $e['type'] === 'spouse' && ( $e['from'] === $parent_id || $e['to'] === $parent_id ) ) {
					$spouse_id = ( $e['from'] === $parent_id ) ? $e['to'] : $e['from'];
					break;
				}
			}

			// Создать ключ пары: сортированный по ID
			$couple_key = $spouse_id ? implode('|', [ min($parent_id, $spouse_id), max($parent_id, $spouse_id) ]) : $parent_id;

			if ( ! isset( $children_by_couple[ $couple_key ] ) ) {
				$children_by_couple[ $couple_key ] = [
					'parents' => [ $parent_id ],
					'children' => [],
				];
				if ( $spouse_id ) $children_by_couple[ $couple_key ]['parents'][] = $spouse_id;
			}

			// Добавить ребёнка ТОЛЬКО если:
			// - он имеет parent-child от одного из родителей этой пары
			$is_direct = false;
			foreach ( $children_by_couple[ $couple_key ]['parents'] as $p_id ) {
				if ( $edge['from'] === $p_id ) {
					$is_direct = true;
					break;
				}
			}
			if ( ! $is_direct ) continue;

			// Убрать дубликаты
			if ( ! in_array( $child_id, $children_by_couple[ $couple_key ]['children'] ) ) {
				$children_by_couple[ $couple_key ]['children'][] = $child_id;
			}
		}

		// 💡 ГЛОБАЛЬНО: будем использовать `connection points` — точки-соединения
		$connection_points = [];

		// Теперь рисуем для каждой родительской пары
		foreach ( $children_by_couple as $couple_key => $data ) {
			$parent_ids = $data['parents'];
			$children_ids = $data['children'];

			if ( count( $children_ids ) === 0 || ! isset( $node_positions[ $parent_ids[0] ] ) ) continue;

			$parent1_pos = $node_positions[ $parent_ids[0] ];
			$parent2_pos = isset( $parent_ids[1], $node_positions[ $parent_ids[1] ] ) ? $node_positions[ $parent_ids[1] ] : null;

			// === Определение центральной точки родителей ===
			if ( $is_horizontal ) {
				// Горизонтальная ориентация: родители слева, дети справа
				$parent_center_y = $parent2_pos
					? ( $parent1_pos['y'] + $parent1_pos['height']/2 + $parent2_pos['y'] + $parent2_pos['height']/2 ) / 2
					: $parent1_pos['y'] + $parent1_pos['height'] / 2;

				$parent_right_x = $parent2_pos
					? max( $parent1_pos['x'] + $parent1_pos['width'], $parent2_pos['x'] + $parent2_pos['width'] )
					: $parent1_pos['x'] + $parent1_pos['width'];

				// Добавить небольшой отступ
				$hub_x = $parent_right_x + 30;
				$hub_y = $parent_center_y;
			} else {
				// Вертикальная ориентация: родители внизу, дети вверху
				$parent_center_x = $parent2_pos
					? ( $parent1_pos['x'] + $parent1_pos['width']/2 + $parent2_pos['x'] + $parent2_pos['width']/2 ) / 2
					: $parent1_pos['x'] + $parent1_pos['width'] / 2;

				$parent_top_y = $parent2_pos
					? min( $parent1_pos['y'], $parent2_pos['y'] )
					: $parent1_pos['y'];

				$hub_x = $parent_center_x;
				$hub_y = $parent_top_y - 30; // точка выше родителей
			}

			// === 1. Линия от родителей к центральной точке (hub) ===
			$hub_line = $dom->createElementNS( 'http://www.w3.org/2000/svg', 'line' );
			if ( $is_horizontal ) {
				$hub_line->setAttribute( 'x1', $parent_right_x );
				$hub_line->setAttribute( 'y1', $parent_center_y );
				$hub_line->setAttribute( 'x2', $hub_x );
				$hub_line->setAttribute( 'y2', $hub_y );
			} else {
				$hub_line->setAttribute( 'x1', $parent_center_x );
				$hub_line->setAttribute( 'y1', $parent_top_y );
				$hub_line->setAttribute( 'x2', $hub_x );
				$hub_line->setAttribute( 'y2', $hub_y );
			}
			$hub_line->setAttribute( 'style', 'stroke:' . $line_color . ';stroke-width:' . $line_width );
			$hub_line->setAttribute( 'class', 'rp-tree-line rp-parent-hub-line' );
			$lines_g->appendChild( $hub_line );

			// === 2. Точка соединения (connection point) ===
			$hub_circle = $dom->createElementNS( 'http://www.w3.org/2000/svg', 'circle' );
			$hub_circle->setAttribute( 'cx', $hub_x );
			$hub_circle->setAttribute( 'cy', $hub_y );
			$hub_circle->setAttribute( 'r', '4' );
			$hub_circle->setAttribute( 'fill', $line_color );
			$hub_circle->setAttribute( 'class', 'rp-connection-point' );
			$lines_g->appendChild( $hub_circle );

			$connection_points[] = [ 'x' => $hub_x, 'y' => $hub_y ];

			// === 3. Линии от hub к детям ===
			foreach ( $children_ids as $child_id ) {
				if ( ! isset( $node_positions[ $child_id ] ) ) continue;

				$child_pos = $node_positions[ $child_id ];

				// Координаты точки подключения к ребёнку
				if ( $is_horizontal ) {
					$child_attach_x = $child_pos['x'];
					$child_attach_y = $child_pos['y'] + $child_pos['height'] / 2;
				} else {
					$child_attach_x = $child_pos['x'] + $child_pos['width'] / 2;
					$child_attach_y = $child_pos['y'] + $child_pos['height']; // нижний край ребёнка → выше родителей!
				}

				// --- Линия от hub к ребёнку: изогнутая или прямая? Сейчас — прямая.
				$child_line = $dom->createElementNS( 'http://www.w3.org/2000/svg', 'line' );
				$child_line->setAttribute( 'x1', $hub_x );
				$child_line->setAttribute( 'y1', $hub_y );
				$child_line->setAttribute( 'x2', $child_attach_x );
				$child_line->setAttribute( 'y2', $child_attach_y );
				$child_line->setAttribute( 'style', 'stroke:' . $line_color . ';stroke-width:' . $line_width );
				$child_line->setAttribute( 'class', 'rp-tree-line rp-hub-child-line' );
				$lines_g->appendChild( $child_line );
			}
		}

		// Теперь нарисовать узлы поверх линий
		$nodes_g = $dom->createElementNS( 'http://www.w3.org/2000/svg', 'g' );
		$nodes_g->setAttribute( 'id', 'rp-tree-nodes' );
		$main_g->appendChild( $nodes_g );

		foreach ( $node_positions as $id => $pos ) {
			$node = $nodes[$id];
			$this->render_node( $dom, $nodes_g, $node, $pos );
		}

		return $dom->saveXML();
	}

	private function render_node( $dom, $svg, $node, $pos ) {
		// Определить цвет рамки по полу из настроек
		$is_female = ( strtolower( $node['sex'] ) === 'f' );
		$box_color = $is_female
			? ( isset( $this->options['female_color'] ) ? esc_attr( $this->options['female_color'] ) : '#FBD27A' )
			: ( isset( $this->options['male_color'] ) ? esc_attr( $this->options['male_color'] ) : '#92DDF9' );
		$box_ry = $is_female ? '10' : '0';

		// Использовать размеры из опций
		$box_width = (int) $this->options['node_width'];
		$box_height = (int) $this->options['node_height'];

		// Пропорциональные размеры фото
		$photo_width = round( $box_width * 0.4 ); // 40% ширины блока
		$photo_height = $box_height; // Высота фото = высоте блока
		$text_start_x = $photo_width + 5;
		$text_width = $box_width - $text_start_x - 5; // Ширина текстовой области

		// Основная группа с классом для интерактивности
		$g = $dom->createElementNS( 'http://www.w3.org/2000/svg', 'g' );
		$g->setAttribute( 'transform', 'translate(' . round( $pos['x'] ) . ',' . round( $pos['y'] ) . ')' );
		$g->setAttribute( 'class', 'rp-tree-node' );
		$g->setAttribute( 'data-person-id', esc_attr( $node['id'] ) );
		if ( ! empty( $node['permalink'] ) ) {
			$g->setAttribute( 'data-permalink', esc_url( $node['permalink'] ) );
		}

		// Фон
		$bg_rect = $dom->createElementNS( 'http://www.w3.org/2000/svg', 'rect' );
		$bg_rect->setAttribute( 'style', 'fill:' . $box_color . ';stroke:none;stroke-width:1' );
		$bg_rect->setAttribute( 'x', '0' );
		$bg_rect->setAttribute( 'y', '0' );
		$bg_rect->setAttribute( 'ry', $box_ry );
		$bg_rect->setAttribute( 'width', $box_width );
		$bg_rect->setAttribute( 'height', $box_height );
		$g->appendChild( $bg_rect );

		// Фото или аватар
		if ( $node['photo_url'] ) {
			$clip_id = 'c' . substr( md5( $node['id'] ), 0, 10 );

			// ClipPath
			$defs = $dom->createElementNS( 'http://www.w3.org/2000/svg', 'defs' );
			$clip_path = $dom->createElementNS( 'http://www.w3.org/2000/svg', 'clipPath' );
			$clip_path->setAttribute( 'id', $clip_id );
			$clip_rect = $dom->createElementNS( 'http://www.w3.org/2000/svg', 'rect' );
			$clip_rect->setAttribute( 'style', 'fill:none;stroke:#000000;stroke-width:1' );
			$clip_rect->setAttribute( 'x', '0' );
			$clip_rect->setAttribute( 'y', '0' );
			$clip_rect->setAttribute( 'ry', $box_ry );
			$clip_rect->setAttribute( 'width', $box_width );
			$clip_rect->setAttribute( 'height', $box_height );
			$clip_path->appendChild( $clip_rect );
			$defs->appendChild( $clip_path );
			$g->appendChild( $defs );

			// Изображение
			$image = $dom->createElementNS( 'http://www.w3.org/2000/svg', 'image' );
			$image->setAttribute( 'clip-path', 'url(#' . $clip_id . ')' );
			$image->setAttributeNS( 'http://www.w3.org/1999/xlink', 'xlink:href', esc_url( $node['photo_url'] ) );
			$image->setAttribute( 'x', '0' );
			$image->setAttribute( 'y', '0' );
			$image->setAttribute( 'width', $photo_width );
			$image->setAttribute( 'height', $photo_height );
			$image->setAttribute( 'preserveAspectRatio', 'none' );
			$g->appendChild( $image );
		}

		// Текст с переносами строк
		$text_group = $dom->createElementNS( 'http://www.w3.org/2000/svg', 'text' );
		$font_size = isset( $this->options['font_size'] ) ? (int) $this->options['font_size'] : 11;
		$font_family = isset( $this->options['font_family'] ) ? esc_attr( $this->options['font_family'] ) : 'Tahoma';
		$text_group->setAttribute( 'style', 'font-size:' . $font_size . 'px;font-family:' . $font_family . ';fill:#000000;' );

		// Разбить имя на части с учетом переноса строк
		$name_lines = $this->split_name_with_wrapping( $node['name'], $text_width, $font_size );
		$y_offset = 12;
		$line_height = 14;
		foreach ( $name_lines as $line ) {
			if ( ! empty( trim( $line ) ) ) {
				$tspan = $dom->createElementNS( 'http://www.w3.org/2000/svg', 'tspan' );
				$tspan->setAttribute( 'x', $text_start_x );
				$tspan->setAttribute( 'y', $y_offset );
				$tspan->textContent = esc_html( trim( $line ) );
				$text_group->appendChild( $tspan );
				$y_offset += $line_height;
			}
		}

		// Даты
		$date_text = $node['birth'];
		if ( ! empty( $node['death'] ) ) {
			$date_text .= '-' . $node['death'];
		}
		if ( ! empty( $date_text ) ) {
			$tspan = $dom->createElementNS( 'http://www.w3.org/2000/svg', 'tspan' );
			$tspan->setAttribute( 'x', $text_start_x );
			$tspan->setAttribute( 'y', $y_offset );
			$tspan->textContent = '(' . esc_html( $date_text ) . ')';
			$text_group->appendChild( $tspan );
		}
		$g->appendChild( $text_group );

		// Рамка
		$border_rect = $dom->createElementNS( 'http://www.w3.org/2000/svg', 'rect' );
		$border_rect->setAttribute( 'style', 'fill:none;stroke:#000000;stroke-width:1' );
		$border_rect->setAttribute( 'x', '0' );
		$border_rect->setAttribute( 'y', '0' );
		$border_rect->setAttribute( 'ry', $box_ry );
		$border_rect->setAttribute( 'width', $box_width );
		$border_rect->setAttribute( 'height', $box_height );
		$g->appendChild( $border_rect );

		$svg->appendChild( $g );
	}

	private function split_name( $full_name ) {
		$parts = [];
		$name = trim( preg_replace( '/\s+/', ' ', $full_name ) );

		// Если есть скобки (девичья фамилия)
		if ( preg_match( '/^(.+?)\s*\(([^)]+)\)\s*(.+)?$/', $name, $matches ) ) {
			$parts[] = trim( $matches[1] );
			$parts[] = '(' . trim( $matches[2] ) . ')';
			if ( ! empty( $matches[3] ) ) {
				$parts[] = trim( $matches[3] );
			}
		} else {
			$name_parts = explode( ' ', $name );
			if ( count( $name_parts ) > 0 ) {
				$parts[] = $name_parts[0];
				if ( count( $name_parts ) > 1 ) {
					$parts[] = implode( ' ', array_slice( $name_parts, 1 ) );
				}
			}
		}
		return $parts;
	}

	/**
	 * Разбить имя на строки с учетом переноса по ширине
	 *
	 * @param string $full_name Полное имя
	 * @param int $max_width Максимальная ширина в пикселях
	 * @param int $font_size Размер шрифта
	 * @return array Массив строк
	 */
	private function split_name_with_wrapping( $full_name, $max_width, $font_size ) {
		$name = trim( preg_replace( '/\s+/', ' ', $full_name ) );
		$lines = [];

		// Приблизительная ширина символа (для русского текста)
		$char_width = $font_size * 0.6;
		$max_chars = floor( $max_width / $char_width );

		// Если есть скобки (девичья фамилия), обработать отдельно
		if ( preg_match( '/^(.+?)\s*\(([^)]+)\)\s*(.+)?$/', $name, $matches ) ) {
			$part1 = trim( $matches[1] );
			$part2 = '(' . trim( $matches[2] ) . ')';
			$part3 = ! empty( $matches[3] ) ? trim( $matches[3] ) : '';

			// Разбить первую часть
			$lines = array_merge( $lines, $this->wrap_text( $part1, $max_chars ) );

			// Скобки на отдельной строке или вместе с предыдущей, если помещается
			if ( ! empty( $lines ) && mb_strlen( end( $lines ) . ' ' . $part2 ) <= $max_chars ) {
				$lines[count($lines) - 1] .= ' ' . $part2;
			} else {
				$lines[] = $part2;
			}

			// Третья часть
			if ( ! empty( $part3 ) ) {
				$lines = array_merge( $lines, $this->wrap_text( $part3, $max_chars ) );
			}
		} else {
			// Обычное имя - разбить по словам
			$lines = $this->wrap_text( $name, $max_chars );
		}

		return $lines;
	}

	/**
	 * Перенос текста по словам с учетом максимальной длины строки
	 *
	 * @param string $text Текст
	 * @param int $max_chars Максимальное количество символов в строке
	 * @return array Массив строк
	 */
	private function wrap_text( $text, $max_chars ) {
		if ( mb_strlen( $text ) <= $max_chars ) {
			return [ $text ];
		}

		$words = explode( ' ', $text );
		$lines = [];
		$current_line = '';

		foreach ( $words as $word ) {
			$test_line = $current_line ? $current_line . ' ' . $word : $word;

			if ( mb_strlen( $test_line ) <= $max_chars ) {
				$current_line = $test_line;
			} else {
				if ( $current_line ) {
					$lines[] = $current_line;
				}

				// Если слово само по себе длиннее max_chars, разбить его
				if ( mb_strlen( $word ) > $max_chars ) {
					$word_len = mb_strlen( $word );
					for ( $i = 0; $i < $word_len; $i += $max_chars ) {
						$chunk = mb_substr( $word, $i, $max_chars );
						if ( $i === 0 ) {
							$current_line = $chunk;
						} else {
							$lines[] = $current_line;
							$current_line = $chunk;
						}
					}
				} else {
					$current_line = $word;
				}
			}
		}

		if ( $current_line ) {
			$lines[] = $current_line;
		}

		return $lines;
	}
}
