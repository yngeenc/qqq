console.log('Приложение Stadium Manager запущено');

function createNotification(message) {
    alert(message);
}

function renderUpcomingMatches(matches) {
    const container = document.getElementById('upcoming-matches');
    if (!container) return;

    if (!matches || matches.length === 0) {
        container.innerHTML = '<p>Нет запланированных матчей.</p>';
        return;
    }

    const list = document.createElement('div');
    list.className = 'upcoming-list';

    matches.forEach(match => {
        const item = document.createElement('div');
        item.className = 'upcoming-item card';
        item.innerHTML = `
            <h4>${match.team1} vs ${match.team2}</h4>
            <p>Арена: ${match.arena || 'Не указана'}</p>
            <p>Статус: ${match.status}</p>
        `;
        list.appendChild(item);
    });

    container.innerHTML = '';
    container.appendChild(list);
}

async function loadUpcomingMatches() {
    try {
        const response = await fetch('/api/upcoming_matches');
        if (!response.ok) {
            throw new Error('Ошибка при загрузке ближайших матчей');
        }

        const data = await response.json();
        renderUpcomingMatches(data.matches);
    } catch (error) {
        const container = document.getElementById('upcoming-matches');
        if (container) {
            container.innerHTML = `<p>Не удалось загрузить матчи: ${error.message}</p>`;
        }
        console.error(error);
    }
}

function updateStatistics() {
    console.log('Статистика обновлена');
}

window.addEventListener('DOMContentLoaded', () => {
    loadUpcomingMatches();
});