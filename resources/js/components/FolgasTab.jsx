import { useEffect, useState } from 'react';
import { Trash2 } from 'lucide-react';
import api from '../lib/api';
import { dataLocal, descreverBloqueio, formatarDataHora } from '../lib/formatar';

// "2030-01-10" -> "2030-01-11": o fim do bloqueio é exclusivo, então um dia inteiro vai até a meia-noite seguinte
function diaSeguinte(valor) {
    const [ano, mes, dia] = valor.split('-').map(Number);
    return dataLocal(new Date(ano, mes - 1, dia + 1));
}

const FORM_VAZIO = { profissional_id: '', diaInteiro: true, data_inicio: '', data_fim: '', hora_inicio: '', hora_fim: '', motivo: '' };

export default function FolgasTab({ dataInicial = dataLocal() }) {
    const [bloqueios, setBloqueios] = useState([]);
    const [profissionais, setProfissionais] = useState([]);
    const [form, setForm] = useState({ ...FORM_VAZIO, data_inicio: dataInicial, data_fim: dataInicial });
    const [salvando, setSalvando] = useState(false);
    const [erro, setErro] = useState(null);
    // Agendamentos que já existiam no período criado: continuam marcados e a dona decide
    const [afetados, setAfetados] = useState([]);

    function carregar() {
        api.get('/api/bloqueios').then(response => setBloqueios(response.data));
    }

    useEffect(() => {
        carregar();
        api.get('/api/profissionais').then(response => setProfissionais(response.data));
    }, []);

    function alterar(campo, valor) {
        setForm(atual => {
            const novo = { ...atual, [campo]: valor };
            // Ao escolher o primeiro dia, o último acompanha se ficaria antes dele
            if (campo === 'data_inicio' && novo.data_fim < valor) novo.data_fim = valor;
            return novo;
        });
    }

    async function handleSubmit(event) {
        event.preventDefault();
        setErro(null);
        setAfetados([]);

        const periodo = form.diaInteiro
            ? { inicio: `${form.data_inicio} 00:00`, fim: `${diaSeguinte(form.data_fim)} 00:00` }
            : { inicio: `${form.data_inicio} ${form.hora_inicio}`, fim: `${form.data_inicio} ${form.hora_fim}` };

        setSalvando(true);
        try {
            const response = await api.post('/api/bloqueios', {
                ...periodo,
                profissional_id: form.profissional_id === '' ? null : Number(form.profissional_id),
                motivo: form.motivo || null,
            });
            setAfetados(response.data.agendamentos_afetados);
            setForm(atual => ({ ...FORM_VAZIO, diaInteiro: atual.diaInteiro, data_inicio: dataLocal(), data_fim: dataLocal() }));
            carregar();
        } catch (error) {
            const dados = error.response?.data;
            const primeiroErro = dados?.errors ? Object.values(dados.errors)[0]?.[0] : null;
            setErro(primeiroErro ?? dados?.message ?? 'Não foi possível salvar. Tente novamente.');
        } finally {
            setSalvando(false);
        }
    }

    function handleExcluir(id) {
        api.delete(`/api/bloqueios/${id}`)
            .then(carregar)
            .catch(() => alert('Não foi possível reabrir a agenda. Tente novamente.'));
    }

    return (
        <div>
            <h1 className="titulo mb-1">Folgas</h1>
            <p className="text-texto-2 text-sm mb-4">Feche a agenda num dia ou num período. As clientes não conseguem marcar nesse horário.</p>

            <form onSubmit={handleSubmit} className="cartao p-4 mb-6 space-y-4">
                <div className="flex gap-2" role="group" aria-label="Duração do bloqueio">
                    {[{ valor: true, label: 'Dia inteiro' }, { valor: false, label: 'Algumas horas' }].map(opcao => (
                        <button
                            key={opcao.label}
                            type="button"
                            onClick={() => alterar('diaInteiro', opcao.valor)}
                            aria-pressed={form.diaInteiro === opcao.valor}
                            className={`flex-1 min-h-11 px-3 rounded-full text-sm font-semibold cursor-pointer transition duration-150 active:scale-95 ${
                                form.diaInteiro === opcao.valor ? 'bg-acento text-sobre-acento' : 'bg-preenchimento text-texto-2'
                            }`}
                        >
                            {opcao.label}
                        </button>
                    ))}
                </div>

                {form.diaInteiro ? (
                    <div className="grid grid-cols-2 gap-3">
                        <div>
                            <label htmlFor="folga-data-inicio" className="rotulo">De</label>
                            <input id="folga-data-inicio" type="date" required min={dataLocal()} value={form.data_inicio}
                                onChange={e => alterar('data_inicio', e.target.value)} className="campo" />
                        </div>
                        <div>
                            <label htmlFor="folga-data-fim" className="rotulo">Até (inclusive)</label>
                            <input id="folga-data-fim" type="date" required min={form.data_inicio} value={form.data_fim}
                                onChange={e => alterar('data_fim', e.target.value)} className="campo" />
                        </div>
                    </div>
                ) : (
                    <div className="space-y-3">
                        <div>
                            <label htmlFor="folga-data" className="rotulo">Dia</label>
                            <input id="folga-data" type="date" required min={dataLocal()} value={form.data_inicio}
                                onChange={e => alterar('data_inicio', e.target.value)} className="campo" />
                        </div>
                        <div className="grid grid-cols-2 gap-3">
                            <div>
                                <label htmlFor="folga-hora-inicio" className="rotulo">Das</label>
                                <input id="folga-hora-inicio" type="time" required value={form.hora_inicio}
                                    onChange={e => alterar('hora_inicio', e.target.value)} className="campo" />
                            </div>
                            <div>
                                <label htmlFor="folga-hora-fim" className="rotulo">Até</label>
                                <input id="folga-hora-fim" type="time" required value={form.hora_fim}
                                    onChange={e => alterar('hora_fim', e.target.value)} className="campo" />
                            </div>
                        </div>
                    </div>
                )}

                {/* Com uma profissional só, fechar a agenda dela é o mesmo que fechar o estabelecimento */}
                {profissionais.length > 1 && (
                    <div>
                        <label htmlFor="folga-profissional" className="rotulo">Quem fica sem atender</label>
                        <select id="folga-profissional" value={form.profissional_id}
                            onChange={e => alterar('profissional_id', e.target.value)} className="campo">
                            <option value="">Todo o estabelecimento</option>
                            {profissionais.map(p => <option key={p.id} value={p.id}>{p.nome}</option>)}
                        </select>
                    </div>
                )}

                <div>
                    <label htmlFor="folga-motivo" className="rotulo">Motivo (opcional, só você vê)</label>
                    <input id="folga-motivo" type="text" maxLength={120} placeholder="Férias, feriado, consulta…" value={form.motivo}
                        onChange={e => alterar('motivo', e.target.value)} className="campo" />
                </div>

                {erro && <p role="alert" className="nota-erro">{erro}</p>}

                <button type="submit" disabled={salvando} className="btn btn-primario w-full">
                    {salvando ? 'Salvando…' : 'Fechar agenda'}
                </button>
            </form>

            {afetados.length > 0 && (
                <div role="status" className="cartao p-4 mb-6 border-l-4 border-aviso">
                    <p className="font-semibold text-texto text-base mb-1">
                        {afetados.length === 1 ? 'Já existe 1 agendamento' : `Já existem ${afetados.length} agendamentos`} nesse período
                    </p>
                    <p className="text-sm text-texto-2 mb-3">Eles continuam marcados. Fale com cada cliente e cancele pela Agenda, se for o caso.</p>
                    <ul className="space-y-1">
                        {afetados.map(a => (
                            <li key={a.id} className="text-sm text-texto">
                                <span className="font-semibold tabular-nums">{formatarDataHora(a.inicio)}</span>
                                {' · '}{a.cliente_nome} · {a.servico_nome}
                            </li>
                        ))}
                    </ul>
                </div>
            )}

            <h2 className="text-base font-semibold text-texto mb-3">Próximas folgas</h2>
            <div className="space-y-3">
                {bloqueios.map(bloqueio => (
                    <div key={bloqueio.id} className="cartao py-2.5 pl-4 pr-1.5 flex justify-between items-center gap-2">
                        <div className="min-w-0">
                            <p className="font-semibold text-texto text-base">{descreverBloqueio(bloqueio)}</p>
                            <p className="text-sm text-texto-2 mt-0.5 truncate">
                                {[bloqueio.profissional_nome ?? (profissionais.length > 1 ? 'Todo o estabelecimento' : null), bloqueio.motivo]
                                    .filter(Boolean).join(' · ') || 'Agenda fechada'}
                            </p>
                        </div>
                        <button onClick={() => handleExcluir(bloqueio.id)} className="btn-icone hover:text-perigo shrink-0" aria-label="Reabrir agenda nesse período">
                            <Trash2 size={19} />
                        </button>
                    </div>
                ))}
                {bloqueios.length === 0 && <p className="text-texto-2 text-base text-center py-10">Nenhuma folga marcada.</p>}
            </div>
        </div>
    );
}
