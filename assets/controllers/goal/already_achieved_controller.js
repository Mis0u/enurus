import { Controller } from '@hotwired/stimulus';
import Swal from 'sweetalert2';
import { enqueueCelebration } from '../../utils/celebration_queue.js';

/**
 * Déclenché une fois par affichage (flash bag lu et vidé côté serveur). L'élément quitte la page
 * dès que ses données sont lues : resté dans le DOM, il partirait dans le cache de Turbo, qui
 * rejouerait la popup à chaque retour sur la page.
 * Pas de confettis ici : contrairement à `goal/achieved_controller.js`, aucun nouvel
 * accomplissement n'a eu lieu — on informe seulement que la cible est déjà derrière soi.
 */
export default class extends Controller {
    static values = { achievements: Array };

    connect() {
        const achievements = this.achievementsValue;

        this.element.remove();
        achievements.forEach(achievement => {
            enqueueCelebration(() => this.#inform(achievement));
        });
    }

    #inform(achievement) {
        return Swal.fire({
            icon: 'info',
            title: achievement.title,
            text: achievement.text,
            confirmButtonText: achievement.confirmButtonText,
            background: '#0f1928',
            color: '#f0f4ff',
            iconColor: '#06b6d4',
            confirmButtonColor: '#f43f5e',
        });
    }
}
