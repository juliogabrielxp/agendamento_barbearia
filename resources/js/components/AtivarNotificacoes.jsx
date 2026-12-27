import { useState } from 'react';
import { Bell, BellOff } from 'lucide-react';
import { usePushNotifications } from '../hooks/usePushNotifications';

const ehIOS = /iphone|ipad|ipod/i.test(navigator.userAgent);

// A dona já sabe do que se trata; o cliente precisa saber o que ganha
const CONVITE_DO_CLIENTE = 'Lembrete na véspera e aviso se o seu horário mudar.';

// convite: só aparece para quem ainda pode ativar; quem já ativou não precisa ver o cartão
export default function AtivarNotificacoes({ publico = 'dona', convite = false }) {
    const { estado, erro, ativar, desativar } = usePushNotifications();
    const [tocouEmAtivar, setTocouEmAtivar] = useState(false);
    // A primeira ativação do navegador pode levar vários segundos
    const [ativando, setAtivando] = useState(false);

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
            ? 'No iPhone: Compartilhar › Adicionar à Tela de Início, e abra por lá.'
            : 'Sem suporte neste navegador.')
        : estado === 'bloqueado'
            ? 'Bloqueadas neste navegador. Libere nas configurações do site.'
            : publico === 'cliente' && CONVITE_DO_CLIENTE;

    return (
        <div className="cartao p-4">
            <div className="flex items-center gap-3">
                <div className="size-10 rounded-xl bg-preenchimento flex items-center justify-center shrink-0">
                    {estado === 'ativo'
                        ? <Bell size={20} className="text-texto" />
                        : <BellOff size={20} className="text-texto-3" />}
                </div>
                <div className="min-w-0 flex-1">
                    <p className="text-base font-semibold text-texto">Notificações</p>
                    {descricao && <p className="text-sm text-texto-2 mt-0.5">{descricao}</p>}
                    {erro && <p role="alert" className="nota-erro mt-1">{erro}</p>}
                </div>
            </div>

            {estado === 'inativo' && (
                <button
                    onClick={handleAtivar}
                    disabled={ativando}
                    className="btn btn-primario mt-4 w-full"
                >
                    {ativando ? 'Ativando…' : 'Ativar'}
                </button>
            )}

            {estado === 'ativo' && (
                <button
                    onClick={desativar}
                    className="btn btn-secundario mt-4 w-full"
                >
                    Desativar
                </button>
            )}
        </div>
    );
}
