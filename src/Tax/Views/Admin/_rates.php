<?php

/**
 * The rates card of a tax class: every dated rate, a form per planned rate
 * and the form for a new rate. The forms post with htmx and swap the card;
 * without htmx they are plain posts answered with a redirect.
 *
 * @var array{rate: string, valid_from: string}                                                                                         $change
 * @var array<string, string>                                                                                                           $changeErrors
 * @var \IgniterShop\Tax\Data\TaxClassSummary                                                                                           $class
 * @var list<array{period: \IgniterShop\Tax\Entities\TaxClass, form: array{rate: string, valid_from: string}, errors: array<string, string>}> $planned
 * @var string                                                                                                                          $today        Y-m-d
 */
$htmx = ' hx-target="#tax-class-rates" hx-swap="outerHTML"';
?>
<div class="card mb-3" id="tax-class-rates">
    <div class="card-header">
        <h3 class="card-title"><?= lang('Tax.admin.rates'); ?></h3>
    </div>
    <div class="table-responsive">
        <table class="table table-vcenter card-table">
            <thead>
            <tr>
                <th><?= lang('Tax.fields.valid_from'); ?></th>
                <th><?= lang('Tax.fields.valid_to'); ?></th>
                <th class="text-end"><?= lang('Tax.fields.rate'); ?></th>
                <th><span class="visually-hidden"><?= lang('App.admin.status'); ?></span></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($class->periods as $period): ?>
                <tr>
                    <td><?= esc(format_date($period->valid_from)); ?></td>
                    <td><?= $period->valid_to === null ? '—' : esc(format_date($period->valid_to)); ?></td>
                    <td class="text-end"><?= esc(lang('Tax.admin.percent', [$period->rateLabel()])); ?></td>
                    <td>
                        <?php if ($class->isCurrent($period)): ?>
                            <span class="badge bg-green-lt"><?= lang('Tax.admin.status.current'); ?></span>
                        <?php elseif ($class->isUpcoming($period)): ?>
                            <span class="badge bg-azure-lt"><?= lang('Tax.admin.status.planned'); ?></span>
                        <?php else: ?>
                            <span class="badge bg-secondary-lt"><?= lang('Tax.admin.status.past'); ?></span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php if ($planned !== []): ?>
        <div class="card-body">
            <h4><?= lang('Tax.admin.planned'); ?></h4>
            <p class="text-secondary"><?= lang('Tax.admin.hints.planned'); ?></p>
            <?php foreach ($planned as $item): ?>
                <?php
                $id      = (int) $item['period']->id;
                $errors  = $item['errors'];
                $correct = url_to('admin-tax-class-rate', $class->code, $id);
                $remove  = url_to('admin-tax-class-rate-delete', $class->code, $id);
                ?>
                <form method="post" action="<?= esc($correct, 'attr'); ?>" hx-post="<?= esc($correct, 'attr'); ?>"<?= $htmx; ?> class="row g-2 align-items-end mb-2" novalidate>
                    <?= csrf_field(); ?>
                    <div class="col-sm-4">
                        <label class="form-label" for="planned-rate-<?= $id; ?>"><?= lang('Tax.fields.rate'); ?></label>
                        <div class="input-group">
                            <input type="text" inputmode="decimal" class="form-control<?= isset($errors['rate']) ? ' is-invalid' : ''; ?>" id="planned-rate-<?= $id; ?>" name="rate"<?= field_aria('planned-' . $id . '-rate', false, isset($errors['rate'])); ?> value="<?= esc($item['form']['rate'], 'attr'); ?>">
                            <span class="input-group-text">%</span>
                        </div>
                    </div>
                    <div class="col-sm-4">
                        <label class="form-label" for="planned-from-<?= $id; ?>"><?= lang('Tax.fields.valid_from'); ?></label>
                        <input type="date" class="form-control<?= isset($errors['valid_from']) ? ' is-invalid' : ''; ?>" id="planned-from-<?= $id; ?>" name="valid_from"<?= field_aria('planned-' . $id . '-valid_from', false, isset($errors['valid_from'])); ?> value="<?= esc($item['form']['valid_from'], 'attr'); ?>" min="<?= esc($today, 'attr'); ?>">
                    </div>
                    <div class="col-sm-4 d-flex gap-2">
                        <button type="submit" class="btn btn-primary"><?= lang('Tax.admin.save'); ?></button>
                        <button type="submit" class="btn btn-outline-danger" form="planned-delete-<?= $id; ?>"><?= lang('Tax.admin.removeRate'); ?></button>
                    </div>
                    <?php foreach ($errors as $key => $message): ?>
                        <div class="col-12 invalid-feedback d-block" id="planned-<?= $id; ?>-<?= esc($key, 'attr'); ?>-error"><?= esc($message); ?></div>
                    <?php endforeach; ?>
                </form>
                <form method="post" id="planned-delete-<?= $id; ?>" action="<?= esc($remove, 'attr'); ?>" hx-post="<?= esc($remove, 'attr'); ?>"<?= $htmx; ?> hx-confirm="<?= esc(lang('Tax.admin.removeRateConfirm'), 'attr'); ?>">
                    <?= csrf_field(); ?>
                </form>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <div class="card-body">
        <?php $action = url_to('admin-tax-class-rate-new', $class->code); ?>
        <h4><?= lang('Tax.admin.changeRate'); ?></h4>
        <p class="text-secondary"><?= lang('Tax.admin.hints.changeRate'); ?></p>
        <form method="post" action="<?= esc($action, 'attr'); ?>" hx-post="<?= esc($action, 'attr'); ?>"<?= $htmx; ?> class="row g-2 align-items-end" novalidate>
            <?= csrf_field(); ?>
            <div class="col-sm-4">
                <label class="form-label required" for="change-rate"><?= lang('Tax.admin.newRate'); ?></label>
                <div class="input-group">
                    <input type="text" inputmode="decimal" class="form-control<?= isset($changeErrors['rate']) ? ' is-invalid' : ''; ?>" id="change-rate" name="rate"<?= field_aria('change-rate', false, isset($changeErrors['rate'])); ?> value="<?= esc($change['rate'], 'attr'); ?>" placeholder="<?= esc(lang('Tax.admin.placeholders.rate'), 'attr'); ?>">
                    <span class="input-group-text">%</span>
                </div>
            </div>
            <div class="col-sm-4">
                <label class="form-label required" for="change-from"><?= lang('Tax.fields.valid_from'); ?></label>
                <input type="date" class="form-control<?= isset($changeErrors['valid_from']) ? ' is-invalid' : ''; ?>" id="change-from" name="valid_from"<?= field_aria('change-valid_from', false, isset($changeErrors['valid_from'])); ?> value="<?= esc($change['valid_from'] === '' ? $today : $change['valid_from'], 'attr'); ?>" min="<?= esc($today, 'attr'); ?>">
            </div>
            <div class="col-sm-4">
                <button type="submit" class="btn btn-primary"><?= lang('Tax.admin.changeRateSubmit'); ?></button>
            </div>
            <?php foreach ($changeErrors as $key => $message): ?>
                <div class="col-12 invalid-feedback d-block" id="change-<?= esc($key, 'attr'); ?>-error"><?= esc($message); ?></div>
            <?php endforeach; ?>
        </form>
    </div>
</div>
