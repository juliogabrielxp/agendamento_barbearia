import { useEffect, useState } from 'react';
import { useLocation, useNavigate } from 'react-router-dom';
import { CircleAlert, CircleCheck } from 'lucide-react';
import api from '../lib/api';
import Estrutura from '../components/Estrutura';
import { MENU_DA_CLIENTE } from '../lib/menus';
import MeusAgendamentosTab from '../components/MeusAgendamentosTab';
import PerfilTab from '../components/PerfilTab';

export default function DashboardCliente() {
    const [dados, setDados] = useState(null);
    const [carregando, setCarregando] = useState(true);
    const [erro, setErro] = useState(false);
    const navigate = useNavigate();
    const location = useLocation();
    const [abaAtiva, setAbaAtiva] = useState(location.state?.aba ?? 'meus-agendamentos');
    const [feedback, setFeedback] = useState(() =>
        location.state?.feedback ? { tipo: 'sucesso', texto: location.state.feedback } : null
    );

    useEffect(() => {
        api.get('/api/me')
            .then(response => setDados(response.data))
            .catch(() => setErro(true))
            .finally(() => setCarregando(false));
    }, []);

    useEffect(() => {
        if (!feedback) return;
        const timer = setTimeout(() => setFeedback(null), 4000);
        return () => clearTimeout(timer);
    }, [feedback]);

    useEffect(() => {
        // Não repete o aviso se a pessoa recarregar a página
        if (location.state) navigate(location.pathname, { replace: true, state: null });
    }, []);

    function mudarAba(aba) {
        if (aba === 'agendar') {
            navigate('/app');
            return;
        }
        setAbaAtiva(aba);
    }

    if (carregando) {
        return <div className="min-h-dvh flex items-center justify-center text-texto-2 text-base">Carregando…</div>;
    }

    if (erro || !dados) {
        return (
            <div className="min-h-dvh flex flex-col items-center justify-center gap-2 px-6">
                <p className="text-texto-2 text-base text-center">Não foi possível carregar seus dados. Faça login novamente.</p>
                <a href="/app/entrar" className="btn btn-primario mt-2">Entrar</a>
            </div>
        );
    }

    return (
        <Estrutura itens={MENU_DA_CLIENTE} ativo={abaAtiva} onMudar={mudarAba}>

            {feedback && (
                <div className="fixed top-17 inset-x-5 mx-auto max-w-[33.5rem] z-20">
                    <div role="status" className="surgir material flex items-center gap-3 rounded-2xl px-4 py-3.5 text-base font-medium text-texto shadow-flutuante">
                        {feedback.tipo === 'sucesso'
                            ? <CircleCheck size={22} className="text-sucesso shrink-0" />
                            : <CircleAlert size={22} className="text-perigo shrink-0" />}
                        {feedback.texto}
                    </div>
                </div>
            )}

            {abaAtiva === 'meus-agendamentos' && <MeusAgendamentosTab />}
            {abaAtiva === 'perfil' && <PerfilTab usuario={dados.user} />}
        </Estrutura>
    );
}
