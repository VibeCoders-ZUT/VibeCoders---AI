import { Controller } from '@hotwired/stimulus';

// Uruchamia wydruk / eksport PDF z poziomu raportu treningowego.
export default class extends Controller {
    print() {
        window.print();
    }
}
