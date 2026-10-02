import dataEntry from './data-entry';

document.addEventListener('alpine:init', () => {
    window.Alpine.data('dataEntry', dataEntry);
});
