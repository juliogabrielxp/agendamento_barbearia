import { useEffect, useState } from 'react';
import api from '../lib/api';

// Guardado entre as páginas para o topo não piscar a cada navegação
let guardado = null;
const ouvintes = new Set();

// Chamar depois de mudar nome ou logo, para o topo acompanhar sem recarregar a página
export function recarregarEstabelecimento() {
    return api.get('/api/estabelecimento')
        .then(({ data }) => {
            guardado = data;
            ouvintes.forEach(avisar => avisar(data));
        })
        .catch(() => {});
}

export function useEstabelecimento() {
    const [estabelecimento, setEstabelecimento] = useState(guardado);

    useEffect(() => {
        ouvintes.add(setEstabelecimento);
        if (!guardado) recarregarEstabelecimento();
        return () => { ouvintes.delete(setEstabelecimento); };
    }, []);

    return estabelecimento;
}
