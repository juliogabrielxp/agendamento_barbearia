import { useEffect, useState } from 'react';
import api from '../lib/api';
import NovoAgendamento from './NovoAgendamento';
import RemarcarAgendamento from './RemarcarAgendamento';
import { dataLocal, descreverBloqueio, formatarDataHora, formatarTelefone } from '../lib/formatar';

const STATUS_CONFIG = {
    pendente: { label: 'Aguardando você', className: 'bg-aviso/12 text-aviso' },
    confirmado: { label: 'Confirmado', className: 'bg-info/12 text-info' },
    concluido: { label: 'Concluído', className: 'bg-sucesso/12 text-sucesso' },
    cancelado: { label: 'Cancelado', className: 'bg-perigo/12 text-perigo' },
};

function formatarHora(dataHora) {
    return new Date(dataHora).toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' });
}

// "sex 11/12": cabe no bloco da hora sem empurrar o nome do serviço
function formatarDia(dataHora) {
    const data = new Date(dataHora);
    const semana = data.toLocaleDateString('pt-BR', { weekday: 'short' }).replace('.', '');
    return `${semana} ${data.toLocaleDateString('pt-BR', { day: '2-digit', month: '2-digit' })}`;
}

export default function AgendaTab({ dataInicial = dataLocal(), onFecharDia }) {
    const [data, setData] = useState(dataInicial);
    const [agendamentos, setAgendamentos] = useState([]);
    const [pendentes, setPendentes] = useState([]);
    const [bloqueiosDoDia, setBloqueiosDoDia] = useState([]);
    const [carregando, setCarregando] = useState(true);
    const [atualizandoId, setAtualizandoId] = useState(null);
    const [erro, setErro] = useState(null);
    const [marcando, setMarcando] = useState(false);
    // { titulo, nome, data, horario } do que a dona acabou de marcar ou remarcar
    const [aviso, setAviso] = useState(null);

    function carregarDia() {
        setCarregando(true);
        api.get(`/api/agenda?data=${data}`)
            .then(response => setAgendamentos(response.data))
            .finally(() => setCarregando(false));
        api.get(`/api/bloqueios?data=${data}`)
            .then(response => setBloqueiosDoDia(response.data))
            .catch(() => setBloqueiosDoDia([]));
    }

    // Pedidos de qualquer dia futuro: a agenda abaixo mostra um dia só
    function carregarPendentes() {
        api.get('/api/agenda/pendentes')
            .then(response => setPendentes(response.data))
            .catch(() => setPendentes([]));
    }

    useEffect(carregarDia, [data]);
    useEffect(carregarPendentes, []);

    // Mostra o dia marcado; se já era ele, o useEffect não dispara e é preciso recarregar
    function mostrarNaAgenda(novo) {
        setMarcando(false);
        setAviso(novo);
        // O formulário some e o cartão novo pode ficar abaixo dos pedidos: o aviso no topo tem de estar à vista
        window.scrollTo({ top: 0 });
        if (novo.data === data) carregarDia();
        else setData(novo.data);
        carregarPendentes();
    }

    function abrirFormulario() {
        setAviso(null);
        setMarcando(true);
    }

    async function atualizarStatus(id, status) {
        setAtualizandoId(id);
        setAviso(null);
        setErro(null);
        try {
            await api.patch(`/api/agenda/${id}/status`, { status });
        } catch (error) {
            setErro(error.response?.data?.message ?? 'Não foi possível atualizar. Tente novamente.');
        } finally {
            setAtualizandoId(null);
            carregarDia();
            carregarPendentes();
        }
    }

    return (
        <div>
            <div className="flex items-center justify-between gap-3 mb-4">
                <h1 className="titulo">Agenda</h1>
                {!marcando && (
                    <button type="button" onClick={abrirFormulario} className="btn btn-primario">Marcar horário</button>
                )}
            </div>

            {marcando && <NovoAgendamento dataInicial={data} onMarcado={novo => mostrarNaAgenda({ titulo: 'Horário marcado', ...novo })} onFechar={() => setMarcando(false)} />}

            {aviso && (
                <p role="status" className="cartao px-4 py-3 mb-6 border-l-4 border-sucesso text-sm text-texto">
                    <span className="font-semibold">{aviso.titulo}</span>
                    {' · '}{aviso.nome} · {formatarDataHora(`${aviso.data} ${aviso.horario}`)}
                </p>
            )}

            {pendentes.length > 0 && (
                <section aria-labelledby="titulo-pendentes" className="mb-6">
                    <h2 id="titulo-pendentes" className="text-base font-semibold text-texto mb-3">
                        Pedidos para confirmar ({pendentes.length})
                    </h2>
                    <div className="space-y-3">
                        {pendentes.map(pedido => (
                            <CartaoDeAgendamento
                                key={pedido.id}
                                agendamento={pedido}
                                mostrarDia
                                ocupado={atualizandoId === pedido.id}
                                onAtualizar={atualizarStatus}
                                onRemarcado={mostrarNaAgenda}
                            />
                        ))}
                    </div>
                </section>
            )}

            {erro && <p role="alert" className="nota-erro mb-4">{erro}</p>}

            <div className="cartao p-4 mb-6">
                <label htmlFor="agenda-data" className="rotulo">Ver agenda do dia</label>
                <div className="flex flex-wrap items-center gap-x-4">
                    <input id="agenda-data" type="date" value={data} onChange={e => setData(e.target.value)} className="campo w-auto" />
                    {data >= dataLocal() && (
                        <button type="button" onClick={() => onFecharDia(data)} className="btn-texto">Fechar este dia</button>
                    )}
                </div>
            </div>

            {bloqueiosDoDia.map(bloqueio => (
                <p key={bloqueio.id} role="status" className="cartao px-4 py-3 mb-3 border-l-4 border-aviso text-sm text-texto">
                    <span className="font-semibold">Agenda fechada</span>
                    {' · '}{descreverBloqueio(bloqueio)}
                    {bloqueio.profissional_nome && ` · ${bloqueio.profissional_nome}`}
                    {bloqueio.motivo && ` · ${bloqueio.motivo}`}
                </p>
            ))}

            {carregando ? (
                <p className="text-texto-2 text-base text-center py-10">Carregando…</p>
            ) : (
                <div className="space-y-3">
                    {agendamentos.map(agendamento => (
                        <CartaoDeAgendamento
                            key={agendamento.id}
                            agendamento={agendamento}
                            ocupado={atualizandoId === agendamento.id}
                            onAtualizar={atualizarStatus}
                            onRemarcado={mostrarNaAgenda}
                        />
                    ))}
                    {agendamentos.length === 0 && <p className="text-texto-2 text-base text-center py-10">Nenhum agendamento para esse dia.</p>}
                </div>
            )}
        </div>
    );
}

function CartaoDeAgendamento({ agendamento, mostrarDia = false, ocupado, onAtualizar, onRemarcado }) {
    const [remarcando, setRemarcando] = useState(false);
    const status = STATUS_CONFIG[agendamento.status] ?? STATUS_CONFIG.confirmado;

    return (
        <div className="cartao p-4">
            <div className="flex items-center gap-3">
                <div className="bg-preenchimento text-texto text-base font-semibold tabular-nums px-2.5 py-1.5 rounded-lg shrink-0 text-center">
                    {mostrarDia && <span className="block text-xs font-medium text-texto-2">{formatarDia(agendamento.inicio)}</span>}
                    {formatarHora(agendamento.inicio)}
                </div>
                <div className="min-w-0 flex-1">
                    <p className="font-semibold text-texto text-base truncate">{agendamento.servico?.nome}</p>
                    <p className="text-sm text-texto-2 truncate">{agendamento.cliente?.nome} · {agendamento.profissional?.nome}</p>
                    {agendamento.cliente?.telefone && (
                        <a href={`tel:${agendamento.cliente.telefone}`} className="text-sm font-medium text-acento tabular-nums">
                            {formatarTelefone(agendamento.cliente.telefone)}
                        </a>
                    )}
                </div>
                {/* Na lista de pedidos o título já diz o status */}
                {!mostrarDia && (
                    <span className={`text-xs font-semibold px-2.5 py-1 rounded-full shrink-0 ${status.className}`}>
                        {status.label}
                    </span>
                )}
            </div>

            {remarcando && (
                <RemarcarAgendamento
                    agendamento={agendamento}
                    onRemarcado={novo => {
                        setRemarcando(false);
                        onRemarcado({ titulo: 'Horário remarcado', nome: agendamento.cliente?.nome, ...novo });
                    }}
                    onFechar={() => setRemarcando(false)}
                />
            )}

            {!remarcando && agendamento.status === 'pendente' && (
                <div className="flex gap-2 mt-4 pt-4 border-t border-separador">
                    <button onClick={() => onAtualizar(agendamento.id, 'confirmado')} disabled={ocupado} className="btn btn-primario flex-1 px-2">
                        Confirmar
                    </button>
                    <button onClick={() => setRemarcando(true)} disabled={ocupado} className="btn btn-secundario flex-1 px-2">
                        Remarcar
                    </button>
                    <button onClick={() => onAtualizar(agendamento.id, 'cancelado')} disabled={ocupado} className="btn btn-secundario flex-1 px-2 text-perigo">
                        Recusar
                    </button>
                </div>
            )}

            {!remarcando && agendamento.status === 'confirmado' && (
                <div className="flex gap-2 mt-4 pt-4 border-t border-separador">
                    <button onClick={() => onAtualizar(agendamento.id, 'concluido')} disabled={ocupado} className="btn btn-primario flex-1 px-2">
                        Concluir
                    </button>
                    <button onClick={() => setRemarcando(true)} disabled={ocupado} className="btn btn-secundario flex-1 px-2">
                        Remarcar
                    </button>
                    <button onClick={() => onAtualizar(agendamento.id, 'cancelado')} disabled={ocupado} className="btn btn-secundario flex-1 px-2 text-perigo">
                        Cancelar
                    </button>
                </div>
            )}
        </div>
    );
}
