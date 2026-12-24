<?php
declare(strict_types=1);

namespace VR\Controller;

use App\Apoio\Dinheiro;
use App\Apoio\Formatador;
use Cake\Core\Configure;
use Cake\Http\Response;
use Cake\I18n\Date;
use Financeiro\Action\Exception\LancamentoRecusadoException;
use Financeiro\Action\GravarAbertura;
use Financeiro\Action\GravarLancamento;
use Financeiro\Action\GravarSaldoInicial;

/**
 * Saldo inicial da VR (HU-33 F1; Figma: Co-vr-saldo-inicial e Ce-vr-saldo-inicial): o saldo da
 * conta em 31/12/2026 e quanto dele já está separado para impostos. Aparece sozinho na primeira vez;
 * depois, se corrige por Configurações.
 */
class SaldoInicialController extends AppController
{
    private const ERRO = 'Informe um valor como 1.234,56.';

    /**
     * GET mostra; POST confere, grava e abre o Início. Já começado, volta ao Início.
     */
    public function index(): ?Response
    {
        if ($this->comecado()) {
            return $this->redirect('/vr');
        }
        $empresa = (string)Configure::read('identidade.empresa.nome');
        $textos = ['saldo' => '', 'impostos' => ''];
        $erros = [];
        $saldo = 0;
        $impostos = 0;
        if ($this->request->is('post')) {
            foreach (array_keys($textos) as $campo) {
                $texto = $this->request->getData($campo);
                $textos[$campo] = is_string($texto) ? $texto : '';
            }
            $saldo = $this->centavos($textos['saldo']);
            $impostos = $this->centavos($textos['impostos']);
            if ($saldo === null) {
                $erros['saldo'] = self::ERRO;
            }
            if ($impostos === null) {
                $erros['impostos'] = self::ERRO;
            } elseif ($saldo !== null && $impostos > $saldo) {
                $erros['impostos'] = 'Não pode passar do saldo.';
            }
            if ($erros === []) {
                try {
                    $this->gravarSaldo()->gravar((int)$saldo, (int)$impostos, 'Conta da ' . $empresa);
                    $this->Flash->sucesso('Pronto. A ' . $empresa . ' começa com o saldo de 31/12/2026.');

                    return $this->redirect('/vr');
                } catch (LancamentoRecusadoException $recusado) {
                    $this->Flash->erro($recusado->getMessage());
                }
            } else {
                $quantos = count($erros);
                $this->Flash->erro(sprintf('Não foi salvo. Confira %d %s.', $quantos, $quantos === 1 ? 'campo' : 'campos'));
            }
        }
        $this->set([
            'titulo' => 'Saldo inicial da ' . $empresa,
            'subtitulo' => 'Só aparece na primeira vez.',
            'secao' => 'inicio',
            'textos' => $textos,
            'erros' => $erros,
            'saldo' => (int)$saldo,
            'impostos' => (int)$impostos,
            'empresa' => $empresa,
            'corrigindo' => false,
        ]);

        return null;
    }

    /**
     * Corrige o saldo de 31/12/2026 depois de começar. O separado para impostos muda em Pagamentos.
     */
    public function corrigir(): ?Response
    {
        if (!$this->comecado()) {
            return $this->redirect(self::SALDO_INICIAL);
        }
        $empresa = (string)Configure::read('identidade.empresa.nome');
        $gravar = $this->gravarSaldo();
        $saldo = $gravar->saldo('Conta da ' . $empresa);
        $texto = Formatador::formatarCampo($saldo);
        $erros = [];
        if ($this->request->is('post')) {
            $texto = (string)$this->request->getData('saldo');
            $novo = $this->centavos($texto);
            if ($novo === null) {
                $erros['saldo'] = self::ERRO;
                $this->Flash->erro('Não foi salvo. Confira 1 campo.');
            } else {
                try {
                    $gravar->corrigir($novo, 'Conta da ' . $empresa);
                    $this->Flash->sucesso('Saldo inicial corrigido: ' . Formatador::formatarMoeda($novo) . '.');

                    return $this->redirect('/vr/configuracoes');
                } catch (LancamentoRecusadoException $recusado) {
                    $this->Flash->erro($recusado->getMessage());
                }
            }
        }
        $this->set([
            'titulo' => 'Corrigir saldo inicial',
            'secao' => 'configuracoes',
            'voltar' => '/vr/configuracoes',
            'textos' => ['saldo' => $texto, 'impostos' => ''],
            'erros' => $erros,
            'saldo' => $saldo,
            'impostos' => 0,
            'empresa' => $empresa,
            'corrigindo' => true,
        ]);
        $this->render('index');

        return null;
    }

    private function gravarSaldo(): GravarSaldoInicial
    {
        return new GravarSaldoInicial(new GravarAbertura(new GravarLancamento(Date::today('America/Sao_Paulo'), $this->usuarioId())));
    }

    /**
     * Texto em formato brasileiro => centavos (vazio é zero). Inválido ou negativo: null.
     */
    private function centavos(string $texto): ?int
    {
        if (trim($texto) === '') {
            return 0;
        }
        $valor = Dinheiro::deTexto($texto);

        return $valor === null || $valor < 0 ? null : $valor;
    }
}
