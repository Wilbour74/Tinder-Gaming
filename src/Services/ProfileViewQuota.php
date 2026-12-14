<?php

namespace App\Services;

use App\Entity\User;
use App\Exception\DailyProfileViewLimitReached;
use Psr\Cache\CacheItemInterface;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

final class ProfileViewQuota
{
    public function __construct(
        private ClockInterface $clock,
        private LockFactory $locks,
        #[Autowire(service: 'cache.remaining_profile_views')]
        private CacheItemPoolInterface $cache,
    ) {
    }

    #[AsEventListener]
    public function onLogin(LoginSuccessEvent $event): void
    {
        $user = $event->getUser();
        if ($user instanceof User) {
            $this->remaining($user);
        }
    }

    public function remaining(User $user): int
    {
        $lock = $this->locks->createLock('profile-views.'.$user->getId());
        $lock->acquire(true);

        try {
            return max(0, $this->dailyItem($user)->get()['remaining']);
        } finally {
            $lock->release();
        }
    }

    /**
     * @param callable(): ?User    $findProfile
     * @param callable(int): ?User $loadProfile
     */
    public function spendOnProfile(User $viewer, callable $findProfile, callable $loadProfile): ?User
    {
        $lock = $this->locks->createLock('profile-views.'.$viewer->getId());
        $lock->acquire(true);

        try {
            $item = $this->dailyItem($viewer);
            $quota = $item->get();
            if (isset($quota['profileId'])) {
                $profile = $loadProfile($quota['profileId']);
                if ($profile !== null) {
                    return $profile;
                }
            }

            if ($quota['remaining'] <= 0) {
                throw new DailyProfileViewLimitReached();
            }

            $profile = $findProfile();
            if ($profile !== null) {
                --$quota['remaining'];
                $quota['profileId'] = $profile->getId();
                $this->save($item->set($quota));
            }

            return $profile;
        } finally {
            $lock->release();
        }
    }

    public function clearCurrentProfile(User $viewer, int $profileId): void
    {
        $lock = $this->locks->createLock('profile-views.'.$viewer->getId());
        $lock->acquire(true);

        try {
            $item = $this->dailyItem($viewer);
            $quota = $item->get();
            if (($quota['profileId'] ?? null) === $profileId) {
                unset($quota['profileId']);
                $this->save($item->set($quota));
            }
        } finally {
            $lock->release();
        }
    }

    private function dailyItem(User $user): CacheItemInterface
    {
        $today = $this->clock->now()->setTimezone(new \DateTimeZone('Europe/Paris'))->setTime(0, 0);
        $item = $this->cache->getItem(sprintf('remaining.user.%d.%s', $user->getId(), $today->format('Y-m-d')));
        $item->expiresAt($today->modify('+1 day'));
        $limit = $user->getSubscription()->getDailyViewLimit();
        $quota = $item->isHit() ? $item->get() : ['limit' => $limit, 'remaining' => $limit];

        if (!$item->isHit() || $quota['limit'] !== $limit) {
            // Les vues utilisées restent comptées quand la formule change en cours de journée.
            $quota['remaining'] += $limit - $quota['limit'];
            $quota['limit'] = $limit;
            $this->save($item->set($quota));
        }

        return $item;
    }

    private function save(CacheItemInterface $item): void
    {
        if (!$this->cache->save($item)) {
            throw new \RuntimeException('Impossible d’enregistrer le quota de vues.');
        }
    }
}
