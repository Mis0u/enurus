<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Voter;

use App\Entity\User;
use App\Entity\WorkoutPartnership;
use App\Security\Voter\WorkoutPartnershipVoter;
use App\Tests\Unit\Service\WorkoutPartnership\CreatesWorkoutPartnershipsTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

final class WorkoutPartnershipVoterTest extends TestCase
{
    use CreatesWorkoutPartnershipsTrait;

    /**
     * @return iterable<string, array{string, string, int}>
     */
    public static function votes(): iterable
    {
        yield 'the partner can respond' => [WorkoutPartnershipVoter::RESPOND, 'partner', Voter::ACCESS_GRANTED];
        yield 'the requester cannot respond' => [WorkoutPartnershipVoter::RESPOND, 'requester', Voter::ACCESS_DENIED];
        yield 'a stranger cannot respond' => [WorkoutPartnershipVoter::RESPOND, 'stranger', Voter::ACCESS_DENIED];
        yield 'the requester can cancel' => [WorkoutPartnershipVoter::CANCEL, 'requester', Voter::ACCESS_GRANTED];
        yield 'the partner cannot cancel' => [WorkoutPartnershipVoter::CANCEL, 'partner', Voter::ACCESS_DENIED];
        yield 'the requester can withdraw' => [WorkoutPartnershipVoter::WITHDRAW, 'requester', Voter::ACCESS_GRANTED];
        yield 'the partner can withdraw' => [WorkoutPartnershipVoter::WITHDRAW, 'partner', Voter::ACCESS_GRANTED];
        yield 'a stranger cannot withdraw' => [WorkoutPartnershipVoter::WITHDRAW, 'stranger', Voter::ACCESS_DENIED];
    }

    #[DataProvider('votes')]
    public function testVote(string $attribute, string $voterRole, int $expected): void
    {
        $partnership = $this->createPartnership();

        self::assertSame($expected, $this->vote($this->userWithRole($partnership, $voterRole), $partnership, $attribute));
    }

    public function testAbstainsOnOtherAttributes(): void
    {
        $partnership = $this->createPartnership();

        self::assertSame(Voter::ACCESS_ABSTAIN, $this->vote($this->partnerOf($partnership), $partnership, 'WORKOUT_VIEW'));
    }

    public function testDeniesAnAnonymousVisitor(): void
    {
        $token = $this->createStub(TokenInterface::class);
        $token->method('getUser')->willReturn(null);

        self::assertSame(
            Voter::ACCESS_DENIED,
            new WorkoutPartnershipVoter()->vote($token, $this->createPartnership(), [WorkoutPartnershipVoter::WITHDRAW]),
        );
    }

    private function userWithRole(WorkoutPartnership $partnership, string $role): User
    {
        return match ($role) {
            'partner' => $this->partnerOf($partnership),
            'requester' => $this->requesterOf($partnership),
            default => $this->createUser('Hugo'),
        };
    }

    private function vote(User $user, WorkoutPartnership $partnership, string $attribute): int
    {
        $token = $this->createStub(TokenInterface::class);
        $token->method('getUser')->willReturn($user);

        return new WorkoutPartnershipVoter()->vote($token, $partnership, [$attribute]);
    }
}
