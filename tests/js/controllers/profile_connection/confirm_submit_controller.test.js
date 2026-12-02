import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { Application } from '@hotwired/stimulus';

vi.mock('../../../../assets/utils/delete_confirmation.js', () => ({
    confirmAction: vi.fn(),
}));

const { confirmAction } = await import('../../../../assets/utils/delete_confirmation.js');
const ConfirmSubmitController = (await import('../../../../assets/controllers/profile_connection/confirm_submit_controller.js')).default;

describe('profile-connection--confirm-submit controller', () => {
    let application;
    let submitted;
    let recordSubmission;

    beforeEach(async () => {
        vi.clearAllMocks();
        document.body.innerHTML = `
            <form action="/fr/connexions/seances-a-deux/1/refuser" method="post"
                  data-controller="profile-connection--confirm-submit"
                  data-action="submit->profile-connection--confirm-submit#submit"
                  data-profile-connection--confirm-submit-title-value="Refuser cette séance à deux ?"
                  data-profile-connection--confirm-submit-text-value="Max ne pourra plus te la proposer."
                  data-profile-connection--confirm-submit-confirm-label-value="Refuser"
                  data-profile-connection--confirm-submit-cancel-label-value="Annuler">
                <button type="submit">Refuser</button>
            </form>
        `;
        submitted = vi.fn();
        // Dernier écouteur : il ne voit que les envois que le contrôleur a laissés passer.
        recordSubmission = (event) => {
            if (!event.defaultPrevented) {
                submitted();
            }
            event.preventDefault();
        };
        document.addEventListener('submit', recordSubmission);
        application = Application.start();
        application.register('profile-connection--confirm-submit', ConfirmSubmitController);
        await new Promise((resolve) => setTimeout(resolve, 0));
    });

    afterEach(() => {
        document.removeEventListener('submit', recordSubmission);
        application.stop();
        document.body.innerHTML = '';
    });

    async function clickSubmit() {
        document.querySelector('button').click();
        await new Promise((resolve) => setTimeout(resolve, 0));
    }

    it('asks for confirmation with the translated texts', async () => {
        confirmAction.mockResolvedValue(false);

        await clickSubmit();

        expect(confirmAction).toHaveBeenCalledWith(expect.objectContaining({
            title: 'Refuser cette séance à deux ?',
            text: 'Max ne pourra plus te la proposer.',
            confirmButtonText: 'Refuser',
            cancelButtonText: 'Annuler',
        }));
    });

    it('sends nothing when cancelled', async () => {
        confirmAction.mockResolvedValue(false);

        await clickSubmit();

        expect(submitted).not.toHaveBeenCalled();
    });

    it('sends the form once confirmed', async () => {
        confirmAction.mockResolvedValue(true);

        await clickSubmit();

        expect(submitted).toHaveBeenCalledTimes(1);
    });
});
