// assets/controllers/vote_controller.js
import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['score'];

    async up() {
        await this.sendVote(1);
    }

    async down() {
        await this.sendVote(-1);
    }

    async sendVote(value) {
        const url = this.element.dataset.voteUrl;
        try {
            const response = await fetch(url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify({ value })
            });
            if (response.ok) {
                const data = await response.json();
                this.scoreTarget.textContent = data.score;
            }
        } catch (error) {
            console.error('Vote error:', error);
        }
    }
}