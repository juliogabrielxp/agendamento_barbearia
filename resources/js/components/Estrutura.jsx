import { Link } from 'react-router-dom';
import ImagemComFallback from './ImagemComFallback';
import { useEstabelecimento } from '../hooks/useEstabelecimento';

/**
 * Moldura de todas as páginas: mesmo topo, mesma largura e mesmo menu na vitrine,
 * no login, na área da cliente e no painel.
 *
 * itens: menu de quem está logado (embaixo no celular, no topo em tela larga).
 * acao: link do topo para quem não tem menu.
 * rodape: barra fixa que toma o lugar do menu no celular (ex.: confirmar horário).
 */
export default function Estrutura({ itens = [], ativo, onMudar, acao, rodape, children }) {
    const estabelecimento = useEstabelecimento();
    // O servidor já põe o nome no <title>: aparece antes de a API responder
    const nome = estabelecimento?.nome ?? document.title;

    return (
        <div className="min-h-dvh">
            <header className="material sticky top-0 z-10 border-b border-separador">
                <div className="max-w-xl mx-auto px-5 h-14 flex items-center justify-between gap-4">
                    <Link to="/app" className="flex min-h-11 min-w-0 items-center gap-2.5 font-semibold text-texto">
                        {estabelecimento?.imagem_url && (
                            <ImagemComFallback src={estabelecimento.imagem_url} nome={nome} tamanho={32} />
                        )}
                        <span className="truncate">{nome}</span>
                    </Link>
                    {acao}
                    {itens.length > 0 && (
                        <nav aria-label="Menu" className="hidden md:flex shrink-0 gap-5">
                            {itens.map(({ id, label }) => (
                                <button
                                    key={id}
                                    type="button"
                                    onClick={() => onMudar(id)}
                                    aria-current={ativo === id ? 'page' : undefined}
                                    className={`min-h-11 text-sm cursor-pointer transition hover:text-texto ${
                                        ativo === id ? 'font-semibold text-texto' : 'font-medium text-texto-2'
                                    }`}
                                >
                                    {label}
                                </button>
                            ))}
                        </nav>
                    )}
                </div>
            </header>

            <main className={`max-w-xl mx-auto px-5 pt-6 ${rodape ? 'pb-44' : 'pb-[calc(6rem+env(safe-area-inset-bottom))]'}`}>
                {children}
            </main>

            {rodape && (
                <div className="surgir material fixed bottom-0 inset-x-0 z-10 border-t border-separador">
                    <div className="max-w-xl mx-auto px-5 pt-3.5 pb-[calc(1rem+env(safe-area-inset-bottom))]">{rodape}</div>
                </div>
            )}

            {!rodape && itens.length > 0 && (
                <nav aria-label="Menu" className="material md:hidden fixed bottom-0 inset-x-0 z-10 flex border-t border-separador pb-[env(safe-area-inset-bottom)]">
                    {itens.map(({ id, label, Icon }) => (
                        <button
                            key={id}
                            type="button"
                            onClick={() => onMudar(id)}
                            aria-current={ativo === id ? 'page' : undefined}
                            className={`flex-1 flex flex-col items-center justify-center gap-0.5 min-h-[3.25rem] pt-1.5 pb-1 text-[0.6875rem] cursor-pointer transition active:opacity-50 ${
                                ativo === id ? 'text-acento font-semibold' : 'text-texto-2 font-medium'
                            }`}
                        >
                            <Icon size={22} strokeWidth={ativo === id ? 2.4 : 1.8} />
                            {label}
                        </button>
                    ))}
                </nav>
            )}
        </div>
    );
}
