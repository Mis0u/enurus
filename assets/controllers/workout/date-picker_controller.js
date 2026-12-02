/* stimulusFetch: 'lazy' */
// assets/controllers/workout/date-picker_controller.js
//
// Calendrier stylé (flatpickr) pour la date d'une séance, à la place du calendrier natif du
// navigateur — celui-ci ne permet pas de différencier visuellement (curseur, couleurs) les
// dates sélectionnables des dates futures désactivées. Le format transmis au serveur
// (yyyy-MM-dd) reste identique à l'input natif, donc aucune conséquence côté validation.
//
// Par défaut, dates passées seulement (une séance ne se saisit pas à l'avance). `futureOnly`
// inverse les bornes : aujourd'hui et après (début d'un objectif de régularité). Sur mobile,
// flatpickr bascule sur le sélecteur natif, qui reçoit les mêmes bornes.

import { Controller } from '@hotwired/stimulus';
import flatpickr from 'flatpickr';
import 'flatpickr/dist/flatpickr.min.css';
import { French } from 'flatpickr/dist/l10n/fr.js';
import { Spanish } from 'flatpickr/dist/l10n/es.js';
import { Italian } from 'flatpickr/dist/l10n/it.js';
import { German } from 'flatpickr/dist/l10n/de.js';
import { Dutch } from 'flatpickr/dist/l10n/nl.js';
import { Polish } from 'flatpickr/dist/l10n/pl.js';
import { Portuguese } from 'flatpickr/dist/l10n/pt.js';

const LOCALES = {
    fr: French,
    es: Spanish,
    it: Italian,
    de: German,
    nl: Dutch,
    pl: Polish,
    pt: Portuguese,
};

export default class extends Controller {
    static values = { locale: String, defaultToday: Boolean, futureOnly: Boolean };

    #flatpickr = null;

    connect() {
        this.#flatpickr = flatpickr(this.element, {
            dateFormat: 'Y-m-d',
            ...this.#boundsOption(),
            locale: LOCALES[this.localeValue] ?? 'default',
            ...this.#defaultDateOption(),
            // Date imposée (séance reprise d'une séance à deux, cf. draft_form.js) : plus de calendrier.
            clickOpens: this.element.dataset.dateLocked !== 'true',
        });

        if (this.element.dataset.dateLocked === 'true') {
            this.#flatpickr.mobileInput?.setAttribute('readonly', '');
        }
    }

    disconnect() {
        this.#flatpickr?.destroy();
    }

    #boundsOption() {
        return this.futureOnlyValue ? { minDate: 'today' } : { maxDate: 'today' };
    }

    // « Aujourd'hui » calculé par le navigateur, comme les bornes : une date posée côté serveur
    // pourrait tomber le lendemain de la date locale de l'utilisateur (fuseau différent, vers
    // minuit) et être refusée par le calendrier. Pas d'événement `change` au pré-remplissage, donc
    // pas de vérification de doublon (controller `date`) tant que l'utilisateur ne change pas la date.
    #defaultDateOption() {
        return this.defaultTodayValue ? { defaultDate: 'today' } : {};
    }
}
