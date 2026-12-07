<?php
/**
 * Guía de una categoría (va dentro de [data-category-guide], debajo de la cuadrícula): bloques,
 * preguntas frecuentes y tips relacionados. Ver app/content/categories.php.
 * @var array $guide ['blocks' => list<array>, 'faq' => list<array>, 'related' => list<array> tips de tip_find()]
 */
?>
<?php partial('content-blocks', ['blocks' => $guide['blocks'], 'faq' => $guide['faq'], 'faq_id' => 'category-faq-title']); ?>
  <?php if ($guide['related'] !== []): ?>
  <section class="tip__related" aria-labelledby="category-related-title">
    <h2 id="category-related-title">Sigue leyendo</h2>
    <ul class="tip-list">
      <?php foreach ($guide['related'] as $other): ?>
      <li><?php partial('tip-card', ['tip' => $other, 'heading' => 'h3']); ?></li>
      <?php endforeach; ?>
    </ul>
  </section>
  <?php endif; ?>
