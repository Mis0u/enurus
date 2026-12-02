import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { Application } from '@hotwired/stimulus';

vi.mock('../../../../assets/utils/delete_confirmation.js', () => ({
    confirmAction: vi.fn(),
    sendActionRequest: vi.fn(),
}));
vi.mock('../../../../assets/utils/toast.js', () => ({
    showErrorToast: vi.fn(),
}));
vi.mock('../../../../assets/controllers/workout/draft_storage.js', () => ({
    saveDraft: vi.fn(),
}));

const { confirmAction, sendActionRequest } = await import('../../../../assets/utils/delete_confirmation.js');
const { showErrorToast } = await import('../../../../assets/utils/toast.js');
const { saveDraft } = await import('../../../../assets/controllers/workout/draft_storage.js');
const WorkoutCopyController = (await import('../../../../assets/controllers/profile_connection/workout_copy_controller.js')).default;

const DRAFT = [{ exerciseId: 'exercise-1', sets: [{ weight: 50, reps: 10, duration: null, distance: null }], prefilled: false }];

describe('profile-connection--workout-copy controller', () => {
    let application;
    let assign;

    function render(dialogs = '') {
        document.body.innerHTML = `
            <div data-controller="profile-connection--workout-copy"
                 data-profile-connection--workout-copy-url-value="/fr/connexions/1/seances/2/copier"
                 data-profile-connection--workout-copy-csrf-token-value="copy-token"
                 data-profile-connection--workout-copy-user-id-value="user-42"
                 data-profile-connection--workout-copy-summary-title-value="Copier cette séance ?"
                 data-profile-connection--workout-copy-accept-label-value="Copier la séance"
                 data-profile-connection--workout-copy-cancel-label-value="Annuler"
                 data-profile-connection--workout-copy-bodyweight-title-value="Poids de corps requis"
                 data-profile-connection--workout-copy-bodyweight-error-value="Poids de corps obligatoire"
                 data-profile-connection--workout-copy-settings-label-value="Aller aux réglages"
                 data-profile-connection--workout-copy-settings-url-value="/fr/reglages"
                 data-profile-connection--workout-copy-close-label-value="Fermer"
                 data-profile-connection--workout-copy-error-value="Copie impossible">
                <button type="button"
                        data-action="click->profile-connection--workout-copy#copy"
                        data-profile-connection--workout-copy-target="button">Copier</button>
                ${dialogs}
            </div>
        `;
    }

    async function clickCopy() {
        document.querySelector('button').click();
        await new Promise((resolve) => setTimeout(resolve, 0));
    }

    beforeEach(() => {
        vi.clearAllMocks();
        assign = vi.fn();
        vi.stubGlobal('location', { ...window.location, assign });
        sendActionRequest.mockResolvedValue({
            ok: true,
            data: { draft: DRAFT, notice: 'Séance copiée depuis user1234', redirectUrl: '/fr/enregistre-seance' },
        });
    });

    afterEach(() => {
        application.stop();
        document.body.innerHTML = '';
        vi.unstubAllGlobals();
    });

    async function start() {
        application = Application.start();
        application.register('profile-connection--workout-copy', WorkoutCopyController);
        await new Promise((resolve) => setTimeout(resolve, 0));
    }

    it('copies right away when nothing is added to the library, then opens the prefilled workout', async () => {
        render();
        await start();

        await clickCopy();

        expect(confirmAction).not.toHaveBeenCalled();
        expect(sendActionRequest).toHaveBeenCalledWith('/fr/connexions/1/seances/2/copier', 'POST', 'copy-token');
        expect(saveDraft).toHaveBeenCalledWith('user-42', { exercises: DRAFT, notice: 'Séance copiée depuis user1234' });
        expect(assign).toHaveBeenCalledWith('/fr/enregistre-seance');
    });

    it('keeps the date and the request of a workout together taken over', async () => {
        sendActionRequest.mockResolvedValue({
            ok: true,
            data: {
                draft: DRAFT,
                notice: 'Séance reprise de Max',
                date: '2026-12-02',
                partnershipId: 'partnership-1',
                redirectUrl: '/fr/enregistre-seance',
            },
        });
        render();
        await start();

        await clickCopy();

        expect(saveDraft).toHaveBeenCalledWith('user-42', {
            exercises: DRAFT,
            notice: 'Séance reprise de Max',
            date: '2026-12-02',
            partnershipId: 'partnership-1',
        });
    });

    it('asks the workout page to open the end-of-workout window when saving as is', async () => {
        render();
        const saveButton = document.createElement('button');
        saveButton.type = 'button';
        saveButton.setAttribute('data-action', 'click->profile-connection--workout-copy#copy');
        saveButton.setAttribute('data-profile-connection--workout-copy-auto-submit-param', 'true');
        saveButton.setAttribute('data-profile-connection--workout-copy-target', 'button');
        document.querySelector('[data-controller]').append(saveButton);
        await start();

        saveButton.click();
        await new Promise((resolve) => setTimeout(resolve, 0));

        expect(saveDraft).toHaveBeenCalledWith('user-42', expect.objectContaining({ autoSubmit: true }));
    });

    it('shows the summary first and copies once accepted', async () => {
        render('<template data-profile-connection--workout-copy-target="summary"><p>Hip thrust</p></template>');
        await start();
        confirmAction.mockResolvedValue(true);

        await clickCopy();

        expect(confirmAction).toHaveBeenCalledWith(expect.objectContaining({
            title: 'Copier cette séance ?',
            html: '<p>Hip thrust</p>',
            confirmButtonText: 'Copier la séance',
            cancelButtonText: 'Annuler',
        }));
        expect(saveDraft).toHaveBeenCalled();
    });

    it('copies nothing when the summary is cancelled', async () => {
        render('<template data-profile-connection--workout-copy-target="summary"><p>Hip thrust</p></template>');
        await start();
        confirmAction.mockResolvedValue(false);

        await clickCopy();

        expect(sendActionRequest).not.toHaveBeenCalled();
        expect(saveDraft).not.toHaveBeenCalled();
    });

    it('explains the missing bodyweight instead of copying', async () => {
        render('<template data-profile-connection--workout-copy-target="bodyweight"><p>Dips</p></template>');
        await start();
        confirmAction.mockResolvedValue(false);

        await clickCopy();

        expect(confirmAction).toHaveBeenCalledWith(expect.objectContaining({
            title: 'Poids de corps requis',
            html: '<p>Dips</p>',
            confirmButtonText: 'Aller aux réglages',
            cancelButtonText: 'Fermer',
        }));
        expect(sendActionRequest).not.toHaveBeenCalled();
        expect(assign).not.toHaveBeenCalled();
    });

    it('leads to the settings from the missing bodyweight dialog', async () => {
        render('<template data-profile-connection--workout-copy-target="bodyweight"><p>Dips</p></template>');
        await start();
        confirmAction.mockResolvedValue(true);

        await clickCopy();

        expect(assign).toHaveBeenCalledWith('/fr/reglages');
    });

    it('reports a bodyweight refused by the server', async () => {
        render();
        await start();
        sendActionRequest.mockResolvedValue({ ok: false, status: 422 });

        await clickCopy();

        expect(showErrorToast).toHaveBeenCalledWith('Poids de corps obligatoire');
        expect(saveDraft).not.toHaveBeenCalled();
        expect(assign).not.toHaveBeenCalled();
    });

    it('reports any other failure and lets the user try again', async () => {
        render();
        await start();
        sendActionRequest.mockResolvedValue({ ok: false, status: 500 });

        await clickCopy();

        expect(showErrorToast).toHaveBeenCalledWith('Copie impossible');
        expect(document.querySelector('button').disabled).toBe(false);
    });
});
