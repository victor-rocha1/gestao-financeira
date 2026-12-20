<?php
declare(strict_types=1);

namespace Victor\Controller;

use App\Apoio\Formatador;
use Cake\Http\Response;
use Cake\I18n\Date;
use Financeiro\Action\Exception\LancamentoRecusadoException;
use Financeiro\Action\GravarAbertura;
use Financeiro\Action\GravarLancamento;
use Financeiro\Enum\TipoConta;
use Financeiro\Form\AberturaForm;
use Financeiro\Service\PosicaoDeAbertura;

/**
 * Abertura do perfil Pessoal (HU-14): a posição de 31/12/2026 em 7 passos. No MVP 1 só
 * funcionam o 1 (Contas e saldos) e o 2 (Reservas e terceiros). Quem grava é a GravarAbertura.
 */
class AberturaController extends AppController
{
    private const ABERTURA = '/pessoal/abertura';

    /**
     * Abre no passo onde parou (o 1 ou o 2).
     */
    public function index(): ?Response
    {
        return $this->passo((string)min(2, (new PosicaoDeAbertura())->ler()['passo']));
    }

    /**
     * GET mostra o passo; POST grava e segue (ou, com "Continuar depois", volta ao Início).
     */
    public function passo(string $passo): ?Response
    {
        $numero = (int)$passo;
        $erros = [];
        $textos = [];
        if ($this->request->is('post')) {
            $lidos = $numero === 1
                ? AberturaForm::saldos($this->request->getData('saldos'))
                : AberturaForm::terceiros($this->request->getData('terceiros'));
            $erros = $lidos['erros'];
            $textos = (array)$this->request->getData();
            if ($erros === []) {
                try {
                    $abertura = new GravarAbertura(new GravarLancamento(Date::today(), $this->usuarioId()));
                    if ($numero === 1) {
                        $abertura->saldos($lidos['valores']);
                    } else {
                        $abertura->terceiros($lidos['valores']);
                    }
                    if ($this->request->getData('depois')) {
                        $this->Flash->sucesso('Abertura guardada. Continue quando quiser.');

                        return $this->redirect('/pessoal');
                    }
                    if ($numero === 1) {
                        return $this->redirect(self::ABERTURA . '/2');
                    }
                    $this->Flash->sucesso('Passos 1 e 2 prontos. Os outros chegam no MVP 2.');

                    return $this->redirect('/pessoal');
                } catch (LancamentoRecusadoException $recusado) {
                    $this->Flash->erro($recusado->getMessage());
                }
            } else {
                $quantos = count($erros);
                $this->Flash->erro(sprintf('Não foi salvo. Confira %d %s.', $quantos, $quantos === 1 ? 'campo' : 'campos'));
            }
        }

        $posicao = (new PosicaoDeAbertura())->ler();
        $contas = $this->fetchTable('Financeiro.Contas')->find()
            ->where(['Contas.arquivada_em IS' => null])
            ->orderBy(['Contas.id' => 'ASC'])
            ->all();
        $comSaldo = array_map(fn(TipoConta $tipo): string => $tipo->value, TipoConta::comSaldo());
        $campo = fn(int $centavos): string => $centavos === 0 ? '' : str_replace(['R$', "\u{a0}", ' '], '', Formatador::formatarMoeda($centavos));

        $this->set([
            'titulo' => 'Abertura de janeiro de 2027',
            'subtitulo' => 'Posição em 31 de dezembro de 2026',
            'secao' => 'abertura',
            'passo' => $numero,
            'posicao' => $posicao,
            'contas' => array_values(array_filter($contas->toList(), fn($conta): bool => in_array($conta->tipo, $comSaldo, true))),
            'pessoas' => array_values(array_filter($contas->toList(), fn($conta): bool => $conta->tipo === TipoConta::Pessoa->value)),
            'erros' => $erros,
            'textos' => $textos,
            'campo' => $campo,
        ]);
        $this->render('index');

        return null;
    }
}
