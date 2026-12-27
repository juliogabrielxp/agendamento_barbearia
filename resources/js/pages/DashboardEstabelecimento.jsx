import { useEffect, useState } from 'react';
import { ChevronLeft } from 'lucide-react';
import api from '../lib/api';
import Estrutura from '../components/Estrutura';
import { MENU_DO_PAINEL } from '../lib/menus';
import ServicosTab from '../components/ServicosTab';
import ProfissionaisTab from '../components/ProfissionaisTab';
import AgendaTab from '../components/AgendaTab';
import FolgasTab from '../components/FolgasTab';
import ConfiguracoesTab from '../components/ConfiguracoesTab';

export default function DashboardEstabelecimento() {
    const [dados, setDados] = useState(null);
    const [carregando, setCarregando] = useState(true);
    const [erro, setErro] = useState(false);
    const [abaAtiva, setAbaAtiva] = useState('agenda');
    // Tela aberta por cima da aba ('folgas' ou 'profissionais'); voltar devolve à aba de onde ela veio
    const [subtela, setSubtela] = useState(null);
    // Dia que a dona via na Agenda ao abrir as folgas: vai preenchido e é restaurado na volta
    const [dataDaAgenda, setDataDaAgenda] = useState(undefined);

    function mudarAba(aba) {
        setAbaAtiva(aba);
        setSubtela(null);
        setDataDaAgenda(undefined);
        window.scrollTo({ top: 0 });
    }

    function abrirSubtela(tela, data) {
        setSubtela(tela);
        setDataDaAgenda(data);
        window.scrollTo({ top: 0 });
    }

    function voltar() {
        setSubtela(null);
        window.scrollTo({ top: 0 });
    }

    useEffect(() => {
        api.get('/api/me')
            .then(response => setDados(response.data))
            .catch(() => setErro(true))
            .finally(() => setCarregando(false));
    }, []);

    if (carregando) {
        return <div className="min-h-dvh flex items-center justify-center text-texto-2 text-base">Carregando…</div>;
    }

    if (erro || !dados) {
        return (
            <div className="min-h-dvh flex flex-col items-center justify-center gap-2 px-6">
                <p className="text-texto-2 text-base text-center">Não foi possível carregar seus dados. Faça login novamente.</p>
                <a href="/app/painel/entrar" className="btn btn-primario mt-2">Entrar</a>
            </div>
        );
    }

    return (
        <Estrutura itens={MENU_DO_PAINEL} ativo={abaAtiva} onMudar={mudarAba}>
                {subtela && (
                    <button type="button" onClick={voltar} className="btn-texto gap-0.5 -ml-1.5 -mt-3 mb-1">
                        <ChevronLeft size={20} />
                        {abaAtiva === 'agenda' ? 'Agenda' : 'Config'}
                    </button>
                )}
                {subtela === 'folgas' && <FolgasTab dataInicial={dataDaAgenda} />}
                {subtela === 'profissionais' && <ProfissionaisTab />}

                {!subtela && abaAtiva === 'agenda' && (
                    <AgendaTab dataInicial={dataDaAgenda} onFecharDia={data => abrirSubtela('folgas', data)} />
                )}
                {!subtela && abaAtiva === 'servicos' && <ServicosTab />}
                {!subtela && abaAtiva === 'configuracoes' && <ConfiguracoesTab onAbrir={tela => abrirSubtela(tela)} />}
        </Estrutura>
    );
}
