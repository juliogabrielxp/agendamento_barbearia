import { useEffect, useMemo, useRef, useState } from 'react';
import { Link, useNavigate, useSearchParams } from 'react-router-dom';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import api from '../lib/api';
import ImagemComFallback from '../components/ImagemComFallback';
import ImagemAmpliavel from '../components/ImagemAmpliavel';
import {
    descreverDiasDeFuncionamento,
    formatarDataHora,
    formatarDuracao,
    formatarPrecoDoServico,
    proximosDias,
} from '../lib/formatar';
import { lerPendente, limparPendente, salvarPendente } from '../lib/agendamentoPendente';

const DIAS = proximosDias(21);

const PERIODOS = [
    { nome: 'Manhã', contem: hora => hora < 12 },
    { nome: 'Tarde', contem: hora => hora >= 12 && hora < 18 },
    { nome: 'Noite', contem: hora => hora >= 18 },
];

export default function Vitrine() {
    const navigate = useNavigate();
    // O serviço fica no endereço: o "voltar" do celular retorna à lista em vez de sair do site
    const [parametros, setParametros] = useSearchParams();

    const [estabelecimento, setEstabelecimento] = useState(null);
    const [erroCarregamento, setErroCarregamento] = useState(false);
    // undefined = ainda verificando; null = visitante sem login
    const [conta, setConta] = useState(undefined);

    const [profissionalEscolhidoId, setProfissionalEscolhidoId] = useState(null);
    const [dataEscolhida, setDataEscolhida] = useState(null);
    const [horarios, setHorarios] = useState([]);
    const [carregandoHorarios, setCarregandoHorarios] = useState(false);
    const [recargaDeHorarios, setRecargaDeHorarios] = useState(0);
    const [horarioEscolhido, setHorarioEscolhido] = useState(null);
    const [mensagem, setMensagem] = useState(null);
    const [enviando, setEnviando] = useState(false);

    // Horário que o cliente tinha escolhido antes de fazer login
    const horarioDesejado = useRef(null);
    const faixaDeDias = useRef(null);

    useEffect(() => {
        api.get('/api/estabelecimento')
            .then(response => setEstabelecimento(response.data))
            .catch(() => setErroCarregamento(true));

        api.get('/api/me')
            .then(response => setConta(response.data))
            .catch(() => setConta(null));
    }, []);

    // Na volta do login, retoma a escolha que ficou guardada
    useEffect(() => {
        if (!estabelecimento) return;

        const pendente = lerPendente();
        limparPendente();
        if (!pendente || !estabelecimento.servicos.some(s => s.id === pendente.servicoId)) return;

        setProfissionalEscolhidoId(pendente.profissionalId);
        setDataEscolhida(pendente.data);
        horarioDesejado.current = pendente.horario;
        setParametros({ servico: pendente.servicoId });
    }, [estabelecimento]);

    const servico = estabelecimento?.servicos.find(s => s.id === Number(parametros.get('servico'))) ?? null;
    const servicoId = servico?.id ?? null;

    // Só os dias em que o estabelecimento atende (sem a informação, todos) e que a dona não fechou
    const diasDeAtendimento = useMemo(
        () => DIAS.filter(dia =>
            (estabelecimento?.dias_de_funcionamento?.includes(dia.diaDaSemana) ?? true)
            && !(estabelecimento?.dias_fechados ?? []).includes(dia.valor)
        ),
        [estabelecimento]
    );

    const profissionaisDoServico = useMemo(
        () => (estabelecimento && servicoId
            ? estabelecimento.profissionais.filter(p => p.servicos.includes(servicoId))
            : []),
        [estabelecimento, servicoId]
    );

    // Com uma profissional só, ela já fica escolhida e a pergunta nem aparece
    const profissionalId = profissionaisDoServico.length === 1
        ? profissionaisDoServico[0].id
        : profissionaisDoServico.find(p => p.id === profissionalEscolhidoId)?.id ?? null;

    // Já abre no primeiro dia de atendimento, para os horários aparecerem sem mais um toque
    const data = dataEscolhida ?? diasDeAtendimento[0]?.valor ?? null;
    const proximoDia = diasDeAtendimento.find(dia => dia.valor > data);

    useEffect(() => {
        window.scrollTo({ top: 0 });
    }, [servicoId]);

    useEffect(() => {
        setHorarioEscolhido(null);

        if (!servicoId || !profissionalId || !data) {
            setHorarios([]);
            return undefined;
        }

        let cancelado = false;
        setCarregandoHorarios(true);

        api.get('/api/horarios-disponiveis', {
            params: { servico_id: servicoId, profissional_id: profissionalId, data },
        })
            .then(response => {
                if (cancelado) return;
                setHorarios(response.data);

                const desejado = horarioDesejado.current;
                horarioDesejado.current = null;
                if (!desejado) return;

                if (response.data.includes(desejado)) {
                    setHorarioEscolhido(desejado);
                } else {
                    setMensagem({ tipo: 'erro', texto: 'O horário que você tinha escolhido não está mais livre. Escolha outro.' });
                }
            })
            .catch(() => !cancelado && setHorarios([]))
            .finally(() => !cancelado && setCarregandoHorarios(false));

        return () => { cancelado = true; };
    }, [servicoId, profissionalId, data, recargaDeHorarios]);

    function escolherServico(id) {
        setProfissionalEscolhidoId(null);
        setDataEscolhida(null);
        setMensagem(null);
        setParametros({ servico: id });
    }

    function voltarAosServicos() {
        setMensagem(null);
        setParametros({});
    }

    function escolherProfissional(id) {
        setProfissionalEscolhidoId(id);
        setMensagem(null);
    }

    function escolherData(valor) {
        setDataEscolhida(valor);
        setMensagem(null);
    }

    // "Ver próximo dia" e a volta do login escolhem dias que podem estar fora da parte visível da faixa
    useEffect(() => {
        const faixa = faixaDeDias.current;
        const dia = faixa?.querySelector('[aria-pressed="true"]');
        if (dia) faixa.scrollLeft = dia.offsetLeft - faixa.offsetLeft - (faixa.clientWidth - dia.offsetWidth) / 2;
    }, [servicoId, profissionalId, data]);

    function irParaLogin(escolha) {
        salvarPendente(escolha);
        navigate('/app/entrar?motivo=agendar');
    }

    async function confirmar() {
        setMensagem(null);
        const escolha = { servicoId, profissionalId, data, horario: horarioEscolhido };

        if (!conta) {
            irParaLogin(escolha);
            return;
        }

        if (!conta.cliente) {
            setMensagem({ tipo: 'erro', texto: 'Você entrou com a conta do estabelecimento. Saia e entre como cliente para agendar.' });
            return;
        }

        setEnviando(true);
        try {
            const response = await api.post('/api/agendamentos', {
                servico_id: servicoId,
                profissional_id: profissionalId,
                inicio: `${data} ${horarioEscolhido}:00`,
            });
            // Quem decide se o horário já está confirmado é o servidor, pelo cadastro do serviço
            const feedback = response.data?.status === 'pendente'
                ? 'Pedido enviado.'
                : 'Horário confirmado.';
            navigate('/app/minha-conta', { state: { feedback } });
        } catch (error) {
            const status = error.response?.status;

            if (status === 401) {
                irParaLogin(escolha);
                return;
            }

            setMensagem({
                tipo: 'erro',
                texto: status === 409
                    ? 'Esse horário acabou de ser ocupado. Escolha outro.'
                    : error.response?.data?.erro ?? 'Não foi possível agendar. Tente novamente.',
            });

            if (status === 409) setRecargaDeHorarios(n => n + 1);
        } finally {
            setEnviando(false);
        }
    }

    if (erroCarregamento) {
        return (
            <div className="min-h-dvh flex items-center justify-center px-6">
                <p className="text-texto-2 text-base text-center">Não foi possível carregar a página. Tente novamente em instantes.</p>
            </div>
        );
    }

    if (!estabelecimento) {
        return <div className="min-h-dvh flex items-center justify-center text-texto-2 text-base">Carregando…</div>;
    }

    if (!servico) {
        return (
            <div className="min-h-dvh max-w-xl mx-auto px-5 pb-[calc(2rem+env(safe-area-inset-bottom))]">
                <nav className="flex justify-end pt-2 min-h-13">
                    <AcessoDaConta conta={conta} />
                </nav>

                <Cabecalho estabelecimento={estabelecimento} />

                <main className="mt-9">
                    <h2 id="titulo-servicos" className="text-lg font-semibold text-texto">Escolha um serviço</h2>
                    {estabelecimento.servicos.length === 0 ? (
                        <p className="text-texto-2 text-base py-6">Nenhum serviço disponível.</p>
                    ) : (
                        <ul aria-labelledby="titulo-servicos" className="mt-1 divide-y divide-separador">
                            {estabelecimento.servicos.map(item => (
                                <LinhaDeServico key={item.id} servico={item} onEscolher={() => escolherServico(item.id)} />
                            ))}
                        </ul>
                    )}
                </main>
            </div>
        );
    }

    return (
        <div className={`min-h-dvh max-w-xl mx-auto px-5 ${horarioEscolhido ? 'pb-56' : 'pb-12'}`}>
            <nav className="pt-2">
                <button type="button" onClick={voltarAosServicos} className="btn-texto gap-0.5 -ml-1.5">
                    <ChevronLeft size={20} /> Serviços
                </button>
            </nav>

            <header className="mt-3">
                <h1 className="titulo-grande">{servico.nome}</h1>
                <p className="text-base text-texto-2 mt-1.5">
                    {formatarDuracao(servico.duracao_em_minutos)} · {formatarPrecoDoServico(servico)}
                </p>
                {servico.requer_confirmacao && (
                    <p className="text-sm text-texto-2 mt-1">
                        Sujeito a confirmação
                    </p>
                )}
            </header>

            <main>
                {profissionaisDoServico.length > 1 && (
                    <Secao id="titulo-profissional" titulo="Profissional">
                        <div className="flex flex-wrap gap-2">
                            {profissionaisDoServico.map(profissional => (
                                <Opcao
                                    key={profissional.id}
                                    ativa={profissional.id === profissionalId}
                                    onClick={() => escolherProfissional(profissional.id)}
                                    className="px-4"
                                >
                                    {profissional.nome}
                                </Opcao>
                            ))}
                        </div>
                    </Secao>
                )}

                {profissionaisDoServico.length === 0 && (
                    <p className="text-base text-texto-2 mt-8">Serviço indisponível no momento.</p>
                )}

                {profissionalId && !data && (
                    <p className="text-base text-texto-2 mt-8">Sem agenda nos próximos dias.</p>
                )}

                {profissionalId && data && (
                    <>
                        <Secao id="titulo-dia" titulo="Dia">
                            <div ref={faixaDeDias} className="flex gap-2 overflow-x-auto -mx-5 px-5 py-1 -my-1 scroll-px-5 snap-x [scrollbar-width:none]">
                                {diasDeAtendimento.map(dia => (
                                    <BotaoDeDia
                                        key={dia.valor}
                                        dia={dia}
                                        ativo={dia.valor === data}
                                        onEscolher={() => escolherData(dia.valor)}
                                    />
                                ))}
                            </div>
                        </Secao>

                        <Secao id="titulo-horario" titulo="Horário">
                            {mensagem && !horarioEscolhido && (
                                <p role="alert" className="nota-erro mb-3">{mensagem.texto}</p>
                            )}
                            {carregandoHorarios ? (
                                <p className="text-base text-texto-2">Carregando…</p>
                            ) : horarios.length === 0 ? (
                                <div>
                                    <p className="text-base text-texto-2">Sem horários nesse dia.</p>
                                    {proximoDia && (
                                        <button type="button" onClick={() => escolherData(proximoDia.valor)} className="btn btn-superficie mt-3">
                                            Ver próximo dia
                                        </button>
                                    )}
                                </div>
                            ) : (
                                <Horarios
                                    horarios={horarios}
                                    escolhido={horarioEscolhido}
                                    onEscolher={horario => { setHorarioEscolhido(horario); setMensagem(null); }}
                                />
                            )}
                        </Secao>
                    </>
                )}
            </main>

            {horarioEscolhido && (
                <div className="surgir material fixed bottom-0 inset-x-0 z-10 border-t border-separador">
                    <div className="max-w-xl mx-auto px-5 pt-3.5 pb-[calc(1rem+env(safe-area-inset-bottom))]">
                        <p role="status" className="text-base font-semibold text-texto first-letter:uppercase">
                            {formatarDataHora(`${data} ${horarioEscolhido}`)}
                        </p>
                        {mensagem && <p role="alert" className="nota-erro mt-0.5">{mensagem.texto}</p>}
                        <button
                            onClick={confirmar}
                            disabled={enviando || conta === undefined}
                            className="btn btn-primario w-full min-h-[3.125rem] mt-3"
                        >
                            {textoDoBotao({ enviando, conta, pedido: servico.requer_confirmacao })}
                        </button>
                    </div>
                </div>
            )}
        </div>
    );
}

function textoDoBotao({ enviando, conta, pedido }) {
    if (enviando) return pedido ? 'Enviando…' : 'Agendando…';
    if (!conta) return pedido ? 'Entrar para pedir' : 'Entrar para confirmar';
    return pedido ? 'Pedir horário' : 'Confirmar';
}

function AcessoDaConta({ conta }) {
    if (conta === undefined) return null;
    if (conta?.estabelecimento) return <Link to="/app/painel" className="btn-texto">Painel</Link>;
    if (conta?.cliente) return <Link to="/app/minha-conta" className="btn-texto">Meus horários</Link>;
    return <Link to="/app/entrar" className="btn-texto">Entrar</Link>;
}

function Cabecalho({ estabelecimento }) {
    return (
        <header className="mt-2">
            {estabelecimento.imagem_url && (
                <div className="mb-4">
                    <ImagemComFallback src={estabelecimento.imagem_url} nome={estabelecimento.nome} tamanho={72} />
                </div>
            )}
            <h1 className="titulo-grande">{estabelecimento.nome}</h1>
            <div className="mt-2 space-y-0.5 text-base text-texto-2">
                {estabelecimento.hora_abertura && (
                    <p>
                        {descreverDiasDeFuncionamento(estabelecimento.dias_de_funcionamento)}, das {estabelecimento.hora_abertura} às {estabelecimento.hora_fechamento}
                    </p>
                )}
                {estabelecimento.endereco && <p>{estabelecimento.endereco}</p>}
                {estabelecimento.telefone && (
                    <a href={`tel:${estabelecimento.telefone.replace(/\D/g, '')}`} className="inline-flex items-center min-h-11 -my-2 underline decoration-separador underline-offset-4 active:opacity-60">
                        {estabelecimento.telefone}
                    </a>
                )}
            </div>
        </header>
    );
}

// A foto fica fora do botão da linha: tocar nela amplia, tocar no resto escolhe o serviço
function LinhaDeServico({ servico, onEscolher }) {
    return (
        <li className="flex items-center gap-3">
            {servico.imagem_url && (
                <ImagemAmpliavel src={servico.imagem_url} nome={servico.nome} tamanho={56} redonda={false} />
            )}
            <button
                type="button"
                onClick={onEscolher}
                className="flex flex-1 min-w-0 items-center gap-3 py-4 text-left cursor-pointer transition-opacity duration-150 active:opacity-50"
            >
                <span className="min-w-0 flex-1">
                    <span className="block text-base font-medium text-texto">{servico.nome}</span>
                    <span className="block text-sm text-texto-2 mt-0.5">
                        {formatarDuracao(servico.duracao_em_minutos)} · {formatarPrecoDoServico(servico)}
                    </span>
                </span>
                <ChevronRight size={18} className="shrink-0 text-texto-3" aria-hidden="true" />
            </button>
        </li>
    );
}

function Secao({ id, titulo, children }) {
    return (
        <section aria-labelledby={id} className="mt-8">
            <h2 id={id} className="text-base font-semibold text-texto mb-3">{titulo}</h2>
            {children}
        </section>
    );
}

function Opcao({ ativa, onClick, className = '', children }) {
    return (
        <button
            type="button"
            onClick={onClick}
            aria-pressed={ativa}
            className={`min-h-11 rounded-xl text-base font-medium cursor-pointer transition duration-150 active:scale-95 ${
                ativa ? 'bg-acento text-sobre-acento' : 'bg-superficie text-texto shadow-cartao'
            } ${className}`}
        >
            {children}
        </button>
    );
}

function BotaoDeDia({ dia, ativo, onEscolher }) {
    const detalhe = `block text-xs ${ativo ? 'opacity-75' : 'text-texto-2'}`;

    return (
        <Opcao ativa={ativo} onClick={onEscolher} className="snap-start shrink-0 w-15 py-2">
            <span className={`${detalhe} capitalize`}>{dia.semana}</span>
            <span className="block text-lg font-semibold leading-tight tabular-nums">{dia.dia}</span>
            <span className={detalhe}>{dia.mes}</span>
        </Opcao>
    );
}

function Horarios({ horarios, escolhido, onEscolher }) {
    return (
        <div className="space-y-5">
            {PERIODOS.map(({ nome, contem }) => {
                const doPeriodo = horarios.filter(horario => contem(Number(horario.slice(0, 2))));
                if (doPeriodo.length === 0) return null;

                return (
                    <div key={nome}>
                        <h3 className="text-sm text-texto-2 mb-2">{nome}</h3>
                        <div className="grid grid-cols-4 gap-2">
                            {doPeriodo.map(horario => (
                                <Opcao key={horario} ativa={horario === escolhido} onClick={() => onEscolher(horario)} className="tabular-nums">
                                    {horario}
                                </Opcao>
                            ))}
                        </div>
                    </div>
                );
            })}
        </div>
    );
}
