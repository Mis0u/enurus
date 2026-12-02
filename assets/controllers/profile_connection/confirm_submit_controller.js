/* stimulusFetch: 'lazy' */
// Demande confirmation (SweetAlert2) avant d'envoyer un formulaire dont l'action est définitive,
// comme refuser une séance à deux. Textes traduits côté serveur, passés en valeurs.

import { Controller } from '@hotwired/stimulus';
import { confirmAction } from '../../utils/delete_confirmation.js';

export default class extends Controller {
    static values = {
        title: String,
        text: String,
        confirmLabel: String,
        cancelLabel: String,
    };

    #confirmed = false;

    async submit(event) {
        if (this.#confirmed) {
            return;
        }

        event.preventDefault();

        const confirmed = await confirmAction({
            icon: 'warning',
            title: this.titleValue,
            text: this.textValue,
            confirmButtonText: this.confirmLabelValue,
            cancelButtonText: this.cancelLabelValue,
        });

        if (confirmed) {
            this.#confirmed = true;
            this.element.requestSubmit();
        }
    }
}
