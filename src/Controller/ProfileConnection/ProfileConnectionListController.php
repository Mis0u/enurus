<?php

declare(strict_types=1);

namespace App\Controller\ProfileConnection;

use App\Entity\User;
use App\Enum\Dashboard\DashboardWidgetEnum;
use App\Form\ProfileConnectionRequestType;
use App\Service\Dashboard\DashboardUnlockService;
use App\Service\Dashboard\DashboardWidgetUnlockResolver;
use App\Service\ProfileSharing\ProfileConnectionOverviewService;
use App\Service\WorkoutPartnership\WorkoutPartnershipInboxBuilder;
use App\Service\WorkoutPartnership\WorkoutPartnershipInboxEntry;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route(path: [
    'fr' => '/connexions',
    'en' => '/connections',
    'it' => '/connessioni',
    'es' => '/conexiones',
    'pt' => '/conexoes',
    'de' => '/verbindungen',
    'nl' => '/verbindingen',
    'pl' => '/polaczenia',
], name: 'app_profile_connection_list', methods: ['GET'])]
#[IsGranted('ROLE_USER')]
final class ProfileConnectionListController extends AbstractController
{
    /**
     * Demande visée par le lien de l'email de séance à deux : si elle n'attend plus de réponse, la
     * page le dit au lieu de ne rien montrer.
     */
    public const string PARTNERSHIP_QUERY_PARAMETER = 'seance-a-deux';

    private const string INVITATION_CODE_PLACEHOLDER = '__CODE__';

    public function __construct(
        private readonly ProfileConnectionOverviewService $overviewService,
        private readonly DashboardUnlockService $dashboardUnlockService,
        private readonly DashboardWidgetUnlockResolver $widgetUnlockResolver,
        private readonly TranslatorInterface $translator,
        private readonly WorkoutPartnershipInboxBuilder $partnershipInboxBuilder,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        $user = $this->getUser();

        if (! $user instanceof User) {
            throw new \LogicException('User must be authenticated.');
        }

        return $this->render('profile_connection/list/index.html.twig', [
            'overview' => $this->overviewService->forUser($user),
            'requestForm' => $this->createForm(ProfileConnectionRequestType::class),
            'isDiscoverable' => $user->isDiscoverable,
            'shareCode' => $user->shareCode,
            'shareWorkoutsChecked' => $user->shareWorkouts && $user->isDiscoverable,
            'nickname' => $user->nickname,
            'sharedWidgets' => $this->buildSharedWidgetRows($user),
            'emailOnConnectionRequest' => $user->emailOnConnectionRequest,
            ...$this->buildInvitationViewData($user),
            ...$this->buildPartnershipViewData($user, $request),
        ]);
    }

    /**
     * @return array{partnershipRequests: list<WorkoutPartnershipInboxEntry>, partnershipUnavailable: bool}
     */
    private function buildPartnershipViewData(User $user, Request $request): array
    {
        $partnershipRequests = $this->partnershipInboxBuilder->build($user);
        $targetedId = $request->query->getString(self::PARTNERSHIP_QUERY_PARAMETER);
        $pendingIds = array_map(
            static fn (WorkoutPartnershipInboxEntry $entry): string => (string) $entry->partnership->id,
            $partnershipRequests,
        );

        return [
            'partnershipRequests' => $partnershipRequests,
            'partnershipUnavailable' => '' !== $targetedId && ! \in_array($targetedId, $pendingIds, true),
        ];
    }

    /**
     * Le lien est envoyé en gabarit : le code de partage peut être régénéré sans recharger la page.
     *
     * @return array{canInvite: bool, invitationUrlTemplate: string, invitationCodePlaceholder: string}
     */
    private function buildInvitationViewData(User $user): array
    {
        return [
            'canInvite' => $user->isDiscoverable && null !== $user->shareCode,
            'invitationUrlTemplate' => $this->generateUrl('app_register', [
                'invitation' => self::INVITATION_CODE_PLACEHOLDER,
            ], UrlGeneratorInterface::ABSOLUTE_URL),
            'invitationCodePlaceholder' => self::INVITATION_CODE_PLACEHOLDER,
        ];
    }

    /**
     * Widgets encore visibles sur son propre dashboard (`hiddenWidgets` déjà appliqué en amont)
     * et partageables — un widget qu'on masque déjà chez soi n'a pas sa place ici, un widget
     * personnel (Connexions) non plus. `hiddenSharedWidgets` ne fait que restreindre davantage,
     * jamais réafficher. `checked`/`disabled` intègrent en plus le
     * verrou en cascade : impossible d'afficher un widget sur le partage tant que le partage de
     * profil et celui des séances ne sont pas tous les deux actifs (cf. les cascades côté
     * ProfileConnectionSharingToggleController / ProfileConnectionWorkoutSharingToggleController).
     *
     * @return array<array{key: string, label: string, checked: bool, disabled: bool}>
     */
    private function buildSharedWidgetRows(User $user): array
    {
        $dashboardState = $this->dashboardUnlockService->getStateForUser($user);
        $unlockedWidgets = $this->widgetUnlockResolver->resolve($user, $dashboardState);
        $sharingLocked = ! $user->isDiscoverable || ! $user->shareWorkouts;

        $rows = [];

        foreach ($unlockedWidgets as $widget => $unlocked) {
            if (! $unlocked || in_array($widget, $user->hiddenWidgets, true) || ! DashboardWidgetEnum::from($widget)->isShareable()) {
                continue;
            }

            $rows[] = [
                'key' => $widget,
                'label' => $this->translator->trans(\sprintf('settings.dashboard_widgets.widget.%s', $widget), [], 'navigation'),
                'checked' => ! $sharingLocked && ! in_array($widget, $user->hiddenSharedWidgets, true),
                'disabled' => $sharingLocked,
            ];
        }

        return $rows;
    }
}
