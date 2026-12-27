import { useEffect, useState } from 'react';
import api from '../lib/api';

// Guardado entre as páginas para o topo não piscar a cada navegação
let guardado = null;

export function useEstabelecimento() {
    const [estabelecimento, setEstabelecimento] = useState(guardado);

    useEffect(() => {
        if (guardado) return;
        api.get('/api/estabelecimento')
            .then(({ data }) => { guardado = data; setEstabelecimento(data); })
            .catch(() => {});
    }, []);

    return estabelecimento;
}
