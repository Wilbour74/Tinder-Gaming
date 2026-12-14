<?php

namespace App\Security;

use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

final class MemberAreaVoter extends Voter
{
    public function __construct(private AccessDecisionManagerInterface $access)
    {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return $attribute === 'MEMBER_AREA';
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        return !$this->access->decide($token, ['ROLE_ADMIN']);
    }
}
