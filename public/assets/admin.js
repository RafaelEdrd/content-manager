// Progressive enhancement. All editing operations also work without JavaScript.
const editor = document.querySelector('form.editor');

if (editor) {
  const body = editor.querySelector('textarea[name="body"]');
  const counter = document.getElementById('body-count');
  let dirty = false;

  const updateCount = () => {
    if (body && counter) counter.textContent = `${[...body.value].length} / 12000 characters`;
  };

  editor.addEventListener('input', () => {
    dirty = true;
    updateCount();
  });
  editor.addEventListener('submit', () => { dirty = false; });
  window.addEventListener('beforeunload', (event) => {
    if (!dirty) return;
    event.preventDefault();
    event.returnValue = '';
  });
  updateCount();
}
