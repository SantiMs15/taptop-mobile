<?php
/**
 * Tarjeta de un artículo de /tips: título, extracto y fecha de actualización. Va dentro de un <li>.
 * @var array $tip artículo de tip_all()
 * @var string $heading 'h2' (lista de /tips) o 'h3' (dentro de otra sección)
 */
$heading = ($heading ?? 'h2') === 'h3' ? 'h3' : 'h2';
?>
<a class="tip-card" href="<?= e('/tips/' . $tip['slug']) ?>">
  <<?= $heading ?> class="tip-card__title"><?= e($tip['title']) ?></<?= $heading ?>>
  <p class="tip-card__text"><?= e($tip['excerpt']) ?></p>
  <p class="tip-card__meta">Actualizado el <time datetime="<?= e($tip['updated']) ?>"><?= e(format_date_es($tip['updated'])) ?></time></p>
</a>
