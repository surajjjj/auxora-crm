<?php
/* Your own copy: one company, no rent. The licence key is entered in Settings, Licence. */
declare(strict_types=1);

function licence(): AuxoraLicence
{
    static $l;
    return $l ??= new AuxoraLicence(STORE . '/licence.json', 'auxora-crm-software', VERSION);
}
function licence_ok(): bool { return !empty(licence()->state()['ok']); }
/** What Settings, Licence shows. */
function licence_box(): array { $s = licence()->state(); return ['valid' => !empty($s['ok'])] + $s + ['server' => AuxoraLicence::server(), 'here' => AuxoraLicence::domain(), 'version' => VERSION]; }
function c_licence(): array { owner_only(); return licence_box(); }
function c_save_licence(array $in): array
{
    owner_only();
    if (cfg('demo')) fail(L('This is switched off in the demo.'), 403);
    throttle('licence:' . ip(), 10, 900);
    $e = licence()->activate((string) ($in['key'] ?? ''));
    if ($e !== '') fail($e, 422, [], ['field' => 'key']);
    audit('licence_on');
    return licence_box();
}
function c_delete_licence(): array
{
    owner_only();
    licence()->release();
    audit('licence_off');
    return licence_box();
}
