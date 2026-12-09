<?php

/**
 * @var \IgniterShop\Customers\Entities\Customer                                                                                                         $customer
 * @var list<\IgniterShop\Customers\Entities\CustomerAddress>                                                                                            $addresses
 * @var array{email: string, status: string, groups: list<string>, created_at: \CodeIgniter\I18n\Time|null, last_active: \CodeIgniter\I18n\Time|null, staff: bool}|null $account
 * @var array{customerId: int, userId: int|null}                                                                                                     $slotParams passed to the cells of the customers.admin.* slots
 * @var bool                                                                                                                                         $canSeeAudit
 */
$title    = $customer->getFullName() !== '' ? $customer->getFullName() : $customer->email;
$date     = static fn (?\CodeIgniter\I18n\Time $time): string => $time === null ? '—' : $time->toLocalizedString(lang('App.formats.dateTime'));
$detail   = [
    'email'        => $customer->email,
    'phone'        => $customer->phone,
    'company_name' => $customer->company_name,
    'company_id'   => $customer->company_id,
    'tax_id'       => $customer->tax_id,
    'vat_id'       => $customer->vat_id,
];
?>
<?= $this->extend(config('Layouts')->admin); ?>

<?= $this->section('title'); ?><?= esc($title); ?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle"><a href="<?= url_to('admin-customers'); ?>"><?= lang('Customers.admin.title'); ?></a></div>
                <h2 class="page-title">
                    <?= esc($title); ?>
                    <?php if ($customer->isAnonymised()): ?>
                        <span class="badge bg-secondary-lt ms-2" data-anonymised><?= lang('Customers.admin.anonymisedBadge'); ?></span>
                    <?php endif; ?>
                </h2>
            </div>
            <?php if (! $customer->isAnonymised()): ?>
                <div class="col-auto ms-auto btn-list">
                    <a href="<?= url_to('admin-customer-edit', $customer->id); ?>" class="btn btn-primary"><?= lang('Customers.admin.edit'); ?></a>
                    <?= slot('customers.admin.actions', $slotParams); ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
<div class="page-body">
    <div class="container-xl">
        <div class="row row-cards">
            <div class="col-lg-4">
                <div class="card mb-3">
                    <div class="card-header"><h3 class="card-title"><?= lang('Customers.admin.contact'); ?></h3></div>
                    <div class="card-body">
                        <dl class="row mb-0">
                            <dt class="col-5"><?= lang('Customers.fields.first_name'); ?> / <?= lang('Customers.fields.last_name'); ?></dt>
                            <dd class="col-7"><?= esc($customer->getFullName() !== '' ? $customer->getFullName() : '—'); ?></dd>
                            <?php foreach ($detail as $field => $value): ?>
                                <dt class="col-5"><?= lang('Customers.fields.' . $field); ?></dt>
                                <dd class="col-7"><?= esc($value ?? '—'); ?></dd>
                            <?php endforeach; ?>
                            <dt class="col-5"><?= lang('Customers.admin.columns.created'); ?></dt>
                            <dd class="col-7"><?= esc($date($customer->created_at)); ?></dd>
                            <?php if ($customer->isAnonymised()): ?>
                                <dt class="col-5"><?= lang('Customers.admin.anonymisedAt'); ?></dt>
                                <dd class="col-7"><?= esc($date($customer->anonymised_at)); ?></dd>
                            <?php endif; ?>
                        </dl>
                    </div>
                </div>

                <div class="card mb-3" data-account>
                    <div class="card-header"><h3 class="card-title"><?= lang('Customers.admin.account.title'); ?></h3></div>
                    <div class="card-body">
                        <?php if ($account === null): ?>
                            <p class="text-secondary mb-0"><?= lang('Customers.admin.account.none'); ?></p>
                        <?php else: ?>
                            <dl class="row mb-0">
                                <dt class="col-5"><?= lang('Customers.fields.email'); ?></dt>
                                <dd class="col-7"><?= esc($account['email']); ?></dd>
                                <dt class="col-5"><?= lang('Customers.admin.account.status'); ?></dt>
                                <dd class="col-7"><span class="badge"><?= lang('Customers.admin.account.statuses.' . $account['status']); ?></span></dd>
                                <dt class="col-5"><?= lang('Customers.admin.account.groups'); ?></dt>
                                <dd class="col-7"><?= esc(implode(', ', $account['groups'])); ?></dd>
                                <dt class="col-5"><?= lang('Customers.admin.account.created'); ?></dt>
                                <dd class="col-7"><?= esc($date($account['created_at'])); ?></dd>
                                <dt class="col-5"><?= lang('Customers.admin.account.lastActive'); ?></dt>
                                <dd class="col-7"><?= esc($date($account['last_active'])); ?></dd>
                            </dl>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="card mb-3" data-consents>
                    <div class="card-header"><h3 class="card-title"><?= lang('Customers.admin.consents.title'); ?></h3></div>
                    <div class="card-body">
                        <dl class="row mb-0">
                            <dt class="col-5"><?= lang('Customers.admin.consents.marketing'); ?></dt>
                            <dd class="col-7"><?= $customer->hasMarketingConsent() ? esc(lang('Customers.admin.consents.grantedAt', [$date($customer->marketing_consent_at)])) : lang('Customers.admin.consents.notGranted'); ?></dd>
                        </dl>
                        <?= slot('customers.admin.consents', $slotParams); ?>
                        <p class="form-hint mt-3 mb-0"><?= lang('Customers.admin.consents.hint'); ?></p>
                    </div>
                </div>

                <?php if ($canSeeAudit): ?>
                    <a href="<?= esc(url_to('admin-audit') . '?' . http_build_query(['subject_type' => 'customer', 'subject_id' => $customer->id]), 'attr'); ?>" class="btn w-100" data-audit-link><?= lang('Customers.admin.auditTrail'); ?></a>
                <?php endif; ?>
            </div>

            <div class="col-lg-8">
                <div class="card mb-3">
                    <div class="card-header"><h3 class="card-title"><?= lang('Customers.admin.addresses'); ?></h3></div>
                    <?php if ($addresses === []): ?>
                        <div class="card-body text-secondary"><?= lang('Customers.admin.noAddresses'); ?></div>
                    <?php else: ?>
                        <div class="card-body">
                            <div class="row g-3">
                                <?php foreach ($addresses as $address): ?>
                                    <div class="col-md-6">
                                        <div class="text-secondary small">
                                            <?= lang('Customers.addressTypes.' . $address->type); ?>
                                            <?php if ($address->is_default): ?><span class="badge ms-1"><?= lang('Customers.admin.default'); ?></span><?php endif; ?>
                                        </div>
                                        <address class="mb-0">
                                            <?= esc($address->name); ?><br>
                                            <?php if ($address->company !== null): ?><?= esc($address->company); ?><br><?php endif; ?>
                                            <?= esc($address->street); ?><br>
                                            <?= esc($address->zip); ?> <?= esc($address->city); ?>, <?= esc($address->country_code); ?>
                                            <?php if ($address->phone !== null): ?><br><?= esc($address->phone); ?><?php endif; ?>
                                        </address>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>

                <?= slot('customers.admin.show', $slotParams); ?>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection(); ?>
