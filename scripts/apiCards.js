async function apiCards() {
    try {
        const response = await fetch(URL_BASE + '/api/apiCard.php');
        const data = await response.json();
        if (!response.ok || !Array.isArray(data)) {
            throw new Error(data && data.error ? data.error : `HTTP ${response.status}`);
        }
        
        const tipoMap = {
            'planets': 0,
            'stars': 1,
            'galaxies': 2,
            'cosmology': 3,
            'others': 4
        };

        
        for (const card of data) {
            const listaIndex = tipoMap[card.tipoTopic];
            if (listaIndex === undefined) continue;
            const topicCard = document.createElement('li');   
            topicCard.classList.add('topic-card');
            
            topicCard.style.background = `url(${URL_BASE}/${card.imgCard}) no-repeat`;
            topicCard.style.backgroundSize = 'cover';
            topicCard.style.backgroundPosition = 'center';
            
            topicCard.innerHTML = `
                <article>
                    <header>
                        <h3>${card.nameTopic}</h3>
                    </header>
                    <footer>
                        <p>${card.descTopic}</p>
                        <a href="${URL_BASE}/userScreen/topic-screen/topic.php?id=${card.id}" class="button">Aprenda Agora</a>
                    </footer>
                </article>
            `;
            
            // ✅ CORREÇÃO 3: Seletor correto
            const lista = document.querySelectorAll('section.topics .topics-cards-list')[listaIndex].appendChild(topicCard);
        }
    } catch (error) {
        console.error('Erro ao carregar cards:', error);
    }
}

apiCards();