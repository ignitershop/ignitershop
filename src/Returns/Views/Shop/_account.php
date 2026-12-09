<?php
/**
 * The withdrawal button in a row of the account order list.
 *
 * @var string                      $url
 * @var \CodeIgniter\I18n\Time|null $deadline
 * @var int                         $withdrawalDays
 */
?>
<a href="<?= esc($url, 'attr'); ?>" class="underline underline-offset-4" data-withdrawal-button<?php if ($deadline !== null) : ?> title="<?= esc(lang('Returns.withdrawal.deadline', [$deadline->toLocalizedString(lang('App.formats.date')), $withdrawalDays]), 'attr'); ?>"<?php endif; ?>><?= esc(lang('Returns.withdrawal.button')); ?></a>
