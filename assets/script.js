document.addEventListener('DOMContentLoaded', () => {
  const category = document.querySelector('[data-kb-category]');
  const suggestion = document.querySelector('[data-kb-suggestion]');
  if (!category || !suggestion) return;

  const updateSuggestion = () => {
    const selected = category.options[category.selectedIndex];
    const text = selected.dataset.suggestion || '';
    suggestion.textContent = text;
    suggestion.parentElement.hidden = !text;
  };

  category.addEventListener('change', updateSuggestion);
  updateSuggestion();
});
