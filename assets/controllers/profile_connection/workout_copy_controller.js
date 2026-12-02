/* stimulusFetch: 'lazy' */
// Bouton « Copier cette séance » sur le détail d'une séance d'une connexion, et « Reprendre sa
// séance » / « Enregistrer sa séance » d'une séance à deux reçue (le brouillon porte alors sa date
// et la demande à relier ; `autoSubmit` ouvre aussitôt la fenêtre de fin pour l'enregistrer). Le contenu des
// fenêtres est préparé côté serveur dans des <template> : poids de corps manquant (copie bloquée),
// sinon récapitulatif des exercices ajoutés à la bibliothèque. Sans <template>, la copie part
// directement. Le brouillon renvoyé remplace toute saisie en cours, puis la page d'enregistrement
// d'une séance le restaure.

import { Controller } from '@hotwired/stimulus';
import { confirmAction, sendActionRequest } from '../../utils/delete_confirmation.js';
import { showErrorToast } from '../../utils/toast.js';
import { saveDraft } from '../workout/draft_storage.js';

const HTTP_UNPROCESSABLE_ENTITY = 422;

export default class extends Controller {
    static targets = ['button', 'summary', 'bodyweight'];

    static values = {
        url: String,
        csrfToken: String,
        userId: String,
        summaryTitle: String,
        acceptLabel: String,
        cancelLabel: String,
        bodyweightTitle: String,
        bodyweightError: String,
        settingsLabel: String,
        settingsUrl: String,
        closeLabel: String,
        error: String,
    };

    async copy({ params } = {}) {
        const autoSubmit = params?.autoSubmit === true;

        if (this.hasBodyweightTarget) {
            await this.#explainMissingBodyweight();
            return;
        }

        if (this.hasSummaryTarget && !(await this.#confirmSummary())) {
            return;
        }

        await this.#sendCopy(autoSubmit);
    }

    async #explainMissingBodyweight() {
        const goToSettings = await confirmAction({
            icon: 'info',
            title: this.bodyweightTitleValue,
            html: this.bodyweightTarget.innerHTML,
            confirmButtonText: this.settingsLabelValue,
            cancelButtonText: this.closeLabelValue,
        });

        if (goToSettings) {
            window.location.assign(this.settingsUrlValue);
        }
    }

    #confirmSummary() {
        return confirmAction({
            title: this.summaryTitleValue,
            html: this.summaryTarget.innerHTML,
            confirmButtonText: this.acceptLabelValue,
            cancelButtonText: this.cancelLabelValue,
        });
    }

    async #sendCopy(autoSubmit) {
        this.#disableButtons(true);
        const result = await sendActionRequest(this.urlValue, 'POST', this.csrfTokenValue);

        if (!result.ok) {
            this.#disableButtons(false);
            showErrorToast(result.status === HTTP_UNPROCESSABLE_ENTITY ? this.bodyweightErrorValue : this.errorValue);
            return;
        }

        const { draft, notice, date, partnershipId } = result.data;
        saveDraft(this.userIdValue, { exercises: draft, notice, date, partnershipId, ...(autoSubmit ? { autoSubmit } : {}) });
        window.location.assign(result.data.redirectUrl);
    }

    #disableButtons(disabled) {
        this.buttonTargets.forEach((button) => {
            button.disabled = disabled;
        });
    }
}
