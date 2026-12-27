import { useEffect, useState } from 'react';
import api from '../lib/api';
import { dataLocal } from '../lib/formatar';

// A dona marca para quem ligou ou mandou mensagem: o cliente não precisa ter conta
export default function NovoAgendamento({ dataInicial, onMarcado, onFechar }) {
    const [servicos, setServicos] = useState([]);
    const [profissionais, setProfissionais] = useState([]);
    const [servicoId, setServicoId] = useState('');
    const [profissionalId, setProfissionalId] = useState('');
    const [data, setData] = useState(dataInicial < dataLocal() ? dataLocal() : dataInicial);
    const [horario, setHorario] = useState('');
    // null = ainda não consultou ou está consultando
    const [horarios, setHorarios] = useState(null);
    const [recarga, setRecarga] = useState(0);
    const [nome, setNome] = useState('');
    const [telefone, setTelefone] = useState('');
    const [salvando, setSalvando] = useState(false);
    const [erro, setErro] = useState(null);

    useEffect(() => {
        Promise.all([api.get('/api/servicos'), api.get('/api/profissionais')])
            .then(([respostaServicos, respostaProfissionais]) => {
                setServicos(respostaServicos.data);
                setProfissionais(respostaProfissionais.data);
            })
            .catch(() => setErro('Não foi possível carregar os serviços. Tente novamente.'));
    }, []);

    const profissionaisDoServico = profissionais.filter(p => p.servicos?.some(s => s.id === Number(servicoId)));

    function escolherServico(id) {
        setServicoId(id);
        const queRealizam = profissionais.filter(p => p.servicos?.some(s => s.id === Number(id)));
        setProfissionalId(queRealizam.length === 1 ? String(queRealizam[0].id) : '');
    }

    useEffect(() => {
        setHorario('');
        setHorarios(null);
        if (!servicoId || !profissionalId || !data) return;

        // Resposta atrasada de uma escolha anterior não pode sobrescrever a atual
        let atual = true;
        api.get('/api/horarios-disponiveis', { params: { servico_id: servicoId, profissional_id: profissionalId, data } })
            .then(response => atual && setHorarios(response.data))
            .catch(() => atual && setErro('Não foi possível carregar os horários. Tente novamente.'));
        return () => { atual = false; };
    }, [servicoId, profissionalId, data, recarga]);

    async function handleSubmit(event) {
        event.preventDefault();
        setErro(null);
        setSalvando(true);
        try {
            await api.post('/api/agenda', {
                servico_id: Number(servicoId),
                profissional_id: Number(profissionalId),
                inicio: `${data} ${horario}`,
                cliente_nome: nome,
                cliente_telefone: telefone,
            });
            onMarcado({ nome: nome.trim(), data, horario });
        } catch (error) {
            const dados = error.response?.data;
            const primeiroErro = dados?.errors ? Object.values(dados.errors)[0]?.[0] : null;
            setErro(primeiroErro ?? dados?.message ?? 'Não foi possível marcar. Tente novamente.');
            // Alguém ocupou o horário nesse meio-tempo: mostra os que sobraram
            if (error.response?.status === 409) setRecarga(n => n + 1);
            setSalvando(false);
        }
    }

    return (
        <form onSubmit={handleSubmit} className="cartao p-4 mb-6 space-y-4">
            <h2 className="text-base font-semibold text-texto">Marcar horário</h2>

            <div>
                <label htmlFor="novo-servico" className="rotulo">Serviço</label>
                <select id="novo-servico" required value={servicoId} onChange={e => escolherServico(e.target.value)} className="campo">
                    <option value="">Escolha…</option>
                    {servicos.map(s => <option key={s.id} value={s.id}>{s.nome}</option>)}
                </select>
                {servicoId && profissionaisDoServico.length === 0 && (
                    <p role="alert" className="nota-erro mt-1">Nenhum profissional realiza este serviço.</p>
                )}
            </div>

            {profissionaisDoServico.length > 1 && (
                <div>
                    <label htmlFor="novo-profissional" className="rotulo">Profissional</label>
                    <select id="novo-profissional" required value={profissionalId} onChange={e => setProfissionalId(e.target.value)} className="campo">
                        <option value="">Escolha…</option>
                        {profissionaisDoServico.map(p => <option key={p.id} value={p.id}>{p.nome}</option>)}
                    </select>
                </div>
            )}

            <div>
                <label htmlFor="novo-data" className="rotulo">Dia</label>
                <input id="novo-data" type="date" required min={dataLocal()} value={data} onChange={e => setData(e.target.value)} className="campo" />
            </div>

            {servicoId && profissionalId && data && (
                <div>
                    <label htmlFor="novo-horario" className="rotulo">Horário</label>
                    <select id="novo-horario" required disabled={!horarios?.length} value={horario} onChange={e => setHorario(e.target.value)} className="campo">
                        <option value="">
                            {horarios === null ? 'Carregando…' : horarios.length === 0 ? 'Nenhum horário livre nesse dia' : 'Escolha…'}
                        </option>
                        {horarios?.map(h => <option key={h} value={h}>{h}</option>)}
                    </select>
                </div>
            )}

            <div>
                <label htmlFor="novo-nome" className="rotulo">Nome do cliente</label>
                <input id="novo-nome" type="text" required maxLength={255} autoComplete="off" value={nome} onChange={e => setNome(e.target.value)} className="campo" />
            </div>
            <div>
                <label htmlFor="novo-telefone" className="rotulo">Telefone com DDD</label>
                <input id="novo-telefone" type="tel" required maxLength={30} autoComplete="off" placeholder="(83) 99999-0000" value={telefone} onChange={e => setTelefone(e.target.value)} className="campo" />
            </div>

            {erro && <p role="alert" className="nota-erro">{erro}</p>}

            <div>
                <button type="submit" disabled={salvando || !horario} className="btn btn-primario w-full">
                    {salvando ? 'Marcando…' : 'Marcar horário'}
                </button>
                <button type="button" onClick={onFechar} className="btn-texto w-full mt-1">Cancelar</button>
            </div>
        </form>
    );
}
