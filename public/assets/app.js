const list = document.getElementById('task-list');
const form = document.getElementById('new-task');

async function loadTasks() {
  const res = await fetch('/api/tasks.php');
  const tasks = await res.json();
  list.innerHTML = tasks.map(t => `<li>${t.title}</li>`).join('');
}

form.addEventListener('submit', async (e) => {
  e.preventDefault();
  const title = document.getElementById('title').value;
  await fetch('/api/tasks.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ title })
  });
  document.getElementById('title').value = '';
  loadTasks();
});

loadTasks();
