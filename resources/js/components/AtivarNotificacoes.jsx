import { useState } from 'react';
import { Bell, BellOff } from 'lucide-react';
import { usePushNotifications } from '../hooks/usePushNotifications';

const ehIOS = /iphone|ipad|ipod/i.test(navigator.userAgent);

const TEXTOS = {
    dona: {
        titulo: 'Notificações de novos agendamentos',
        ativo: 'Este aparelho recebe um aviso a cada novo agendamento.',
        inativo: 'Receba um aviso neste aparelho sempre que um cliente agendar.',
    },
    cliente: {
        titulo: 'Avisos do seu horário',
        ativo: 'Este aparelho recebe um lembrete na véspera e um aviso se seu horário for confirmado, remarcado ou cancelado.',
        inativo: 'Receba um lembrete na véspera e um aviso se seu horário for confirmado, remarcado ou cancelado.',
    },
};

const BLOQUEADO = 'As notificações estão bloqueadas neste navegador. Libere nas configurações do site e volte aqui.';

// convite: só aparece para quem ainda pode ativar; quem já ativou não precisa ver o cartão
export default function AtivarNotificacoes({ publico = 'dona', convite = false }) {
    const { estado, erro, ativar, desativar } = usePushNotifications();
    const [tocouEmAtivar, setTocouEmAtivar] = useState(false);
    // A primeira ativação do navegador pode levar vários segundos
    const [ativando, setAtivando] = useState(false);
    const textos = TEXTOS[publico];

    if (estado === 'carregando') return null;

    const podeAtivar = estado === 'inativo' || (estado === 'nao-suportado' && ehIOS);
    // Depois do toque o cartão fica, para mostrar o resultado em vez de sumir
    if (convite && !podeAtivar && !tocouEmAtivar) return null;

    async function handleAtivar() {
        setTocouEmAtivar(true);
        setAtivando(true);
        await ativar();
        setAtivando(false);
    }

    const descricao = estado === 'nao-suportado'
        ? (ehIOS
            ? 'No iPhone, instale o app primeiro: toque em Compartilhar, depois em Adicionar à Tela de Início, e abra o app por lá.'
            : 'Este navegador não suporta notificações.')
        : estado === 'bloqueado' ? BLOQUEADO : textos[estado];

    return (
        <div className="cartao p-4">
            <div className="flex items-start gap-3">
                <div className="size-10 rounded-xl bg-preenchimento flex items-center justify-center shrink-0">
                    {estado === 'ativo'
                        ? <Bell size={20} className="text-texto" />
                        : <BellOff size={20} className="text-texto-3" />}
                </div>
                <div className="min-w-0 flex-1">
                    <p className="text-base font-semibold text-texto">{textos.titulo}</p>
                    <p className="text-sm text-texto-2 mt-0.5">{descricao}</p>
                    {erro && <p role="alert" className="nota-erro mt-1">{erro}</p>}
                </div>
            </div>

            {estado === 'inativo' && (
                <button
                    onClick={handleAtivar}
                    disabled={ativando}
                    className="btn btn-primario mt-4 w-full"
                >
                    {ativando ? 'Ativando…' : 'Ativar notificações'}
                </button>
            )}

            {estado === 'ativo' && (
                <button
                    onClick={desativar}
                    className="btn btn-secundario mt-4 w-full"
                >
                    Desativar neste aparelho
                </button>
            )}
        </div>
    );
}
