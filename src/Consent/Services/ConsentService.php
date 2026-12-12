<?php

declare(strict_types=1);

namespace IgniterShop\Consent\Services;

use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\I18n\Time;
use IgniterShop\Consent\Libraries\ConsentChoice;
use IgniterShop\Consent\Libraries\ConsentCookie;
use IgniterShop\Consent\Libraries\Tools;
use Michalsn\CodeIgniterUuid\Uuid;

/**
 * The visitor's consent: the current choice (none when it is missing,
 * older than the banner's version or the lifetime), and recording a new
 * one as proof (consent_records).
 *
 * @internal
 */
final readonly class ConsentService
{
    private ConsentCookie $cookie;
    private Tools $tools;

    public function __construct(?ConsentCookie $cookie = null, ?Tools $tools = null)
    {
        $this->cookie = $cookie ?? new ConsentCookie();
        $this->tools  = $tools ?? new Tools();
    }

    /**
     * The choice that still applies, or null: the banner should ask (no choice,
     * an older version, or a category on offer that the choice never saw).
     */
    public function current(RequestInterface $request): ?ConsentChoice
    {
        $choice = $this->cookie->read($request);

        if ($choice === null || $choice->version !== $this->tools->version()) {
            return null;
        }

        // A category that was not on offer when the visitor chose (a tool added
        // since) has not been asked about: ask again
        if (array_diff(array_keys($this->tools->offer()), $choice->offered) !== []) {
            return null;
        }

        return $choice;
    }

    /**
     * Records a choice, keeping the visitor's consent id when there is one.
     */
    public function record(?ConsentChoice $previous, bool $analytics, bool $marketing): ConsentChoice
    {
        $now    = Time::now();
        $choice = new ConsentChoice(
            $previous instanceof ConsentChoice ? $previous->id : (new Uuid())->ulid()->toBase32(),
            $this->tools->version(),
            $analytics,
            $marketing,
            $now->getTimestamp(),
            array_keys($this->tools->offer()),
        );

        db_connect()->table('consent_records')->insert([
            'consent_id' => $choice->id,
            'version'    => $choice->version,
            'analytics'  => (int) $analytics,
            'marketing'  => (int) $marketing,
            'created_at' => $now->toDateTimeString(),
        ]);

        return $choice;
    }
}
