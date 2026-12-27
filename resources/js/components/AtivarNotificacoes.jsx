import { Bell, BellOff } from 'lucide-react';
import { usePushNotifications } from '../hooks/usePushNotifications';

const ehIOS = /iphone|ipad|ipod/i.test(navigator.userAgent);

const DESCRICOES = {
    bloqueado: 'Bloqueadas neste navegador. Libere nas configurações do site.',
};

export default function AtivarNotificacoes() {
    const { estado, erro, ativar, desativar } = usePushNotifications();

    if (estado === 'carregando') return null;

    const descricao = estado === 'nao-suportado'
        ? (ehIOS
            ? 'No iPhone: Compartilhar › Adicionar à Tela de Início, e abra por lá.'
            : 'Sem suporte neste navegador.')
        : DESCRICOES[estado];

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
                    onClick={ativar}
                    className="btn btn-primario mt-4 w-full"
                >
                    Ativar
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
