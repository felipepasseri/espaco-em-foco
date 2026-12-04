<?php
/**
 * Login social — regras de conta (banco). Decisões do responsável (03/12/2026):
 *  - conta já vinculada a esse Google/Microsoft: entra;
 *  - conta com o mesmo e-mail: vincula e entra SÓ se o provedor garante o e-mail; senão pede senha;
 *  - sem conta: cria (e-mail já verificado pelo provedor) depois do aceite dos Termos.
 */
declare(strict_types=1);

require_once __DIR__ . '/provedores.php';

final class ResultadoOAuth
{
    public const LOGADO = 'logado';      // conta existente (já vinculada ou vinculada agora)
    public const CRIADO = 'criado';      // conta nova criada agora
    public const PENDENTE = 'pendente';  // sem conta e sem aceite dos Termos: vai para "Seu Perfil"

    public function __construct(
        public readonly string $tipo,
        public readonly ?string $email = null,
        public readonly bool $precisaPerfil = false,
    ) {
    }
}

final class ServicoOAuth
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function entrar(IdentidadeOAuth $id, bool $termosAceitos): ResultadoOAuth
    {
        // 1) Já vinculada: o "sub" do provedor identifica a pessoa (o e-mail pode mudar)
        $vinculada = $this->emailVinculado($id);
        if ($vinculada !== null) {
            $this->pdo->prepare('UPDATE user_oauth SET ultimo_acesso = NOW() WHERE provedor = ? AND sujeito = ?')
                ->execute([$id->provedor, $id->sujeito]);
            return new ResultadoOAuth(ResultadoOAuth::LOGADO, $vinculada['email'], $this->semApelido($vinculada));
        }

        if ($id->email === null) {
            throw new ErroOAuth('email_ausente', 'Provedor não informou e-mail');
        }

        // 2) Conta com o mesmo e-mail
        $conta = $this->contaPorEmail($id->email);
        if ($conta !== null) {
            if (!$id->emailConfiavel) {
                throw new ErroOAuth('vinculo_nao_confiavel', 'E-mail não garantido pelo provedor');
            }
            $this->vincular($conta, $id);
            return new ResultadoOAuth(ResultadoOAuth::LOGADO, $conta['email'], $this->semApelido($conta));
        }

        // 3) Conta nova
        if (!$termosAceitos) {
            return new ResultadoOAuth(ResultadoOAuth::PENDENTE);
        }
        return new ResultadoOAuth(ResultadoOAuth::CRIADO, $this->criarConta($id), true);
    }

    /** Cria a conta (mesmas tabelas do cadastro por e-mail) já com o vínculo. Devolve o e-mail. */
    public function criarConta(IdentidadeOAuth $id): string
    {
        if ($id->email === null) {
            throw new ErroOAuth('email_ausente', 'Provedor não informou e-mail');
        }
        $this->pdo->beginTransaction();
        try {
            // Sem senha conhecida: hash de um valor aleatório descartado. A pessoa pode criar uma
            // senha depois por "Esqueci minha senha" (código enviado ao e-mail).
            $this->pdo->prepare('INSERT INTO user (email, nome, sobrenome, senha, email_verified) VALUES (?, ?, ?, ?, 1)')
                ->execute([$id->email, $id->nome, $id->sobrenome, self::senhaInutilizavel()]);
            $this->pdo->prepare('INSERT INTO userlevel (emailLevel, userlevel) VALUES (?, 1)')->execute([$id->email]);
            $this->pdo->prepare('INSERT INTO userpoints (emailPoints, userpoints) VALUES (?, 0)')->execute([$id->email]);
            $this->pdo->prepare('INSERT INTO userroles (emailRoles, codTypeRoles) VALUES (?, 0)')->execute([$id->email]);
            $this->inserirVinculo($id->email, $id);
            $this->pdo->commit();
            return $id->email;
        } catch (PDOException $e) {
            $this->pdo->rollBack();
            if ($e->getCode() === '23000') {
                // Alguém criou a mesma conta (ou o mesmo vínculo) entre a verificação e o INSERT
                throw new ErroOAuth('conta_em_uso', 'Conta ou vínculo criado em paralelo');
            }
            throw $e;
        }
    }

    private function vincular(array $conta, IdentidadeOAuth $id): void
    {
        $this->pdo->beginTransaction();
        try {
            $this->inserirVinculo($conta['email'], $id);
            if ((int) $conta['email_verified'] === 0) {
                // Conta criada com senha e nunca confirmada: quem definiu essa senha não provou ser
                // dono do e-mail. Agora o provedor provou: confirma e descarta a senha antiga
                // (evita que alguém pré-cadastre o e-mail de outra pessoa e espere o vínculo).
                $this->pdo->prepare('UPDATE user SET email_verified = 1, senha = ? WHERE email = ?')
                    ->execute([self::senhaInutilizavel(), $conta['email']]);
                $this->pdo->prepare('DELETE FROM email_verifications WHERE user_email = ?')->execute([$conta['email']]);
            }
            $this->pdo->commit();
        } catch (PDOException $e) {
            $this->pdo->rollBack();
            if ($e->getCode() === '23000') {
                throw new ErroOAuth('conta_em_uso', 'Vínculo criado em paralelo');
            }
            throw $e;
        }
    }

    private function inserirVinculo(string $email, IdentidadeOAuth $id): void
    {
        $this->pdo->prepare('INSERT INTO user_oauth (email_usuario, provedor, sujeito, email_provedor, data_vinculo, ultimo_acesso)
                             VALUES (?, ?, ?, ?, NOW(), NOW())')
            ->execute([$email, $id->provedor, $id->sujeito, $id->email]);
    }

    private function emailVinculado(IdentidadeOAuth $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT u.email, u.nomeDeUsuario FROM user_oauth o
                                     JOIN user u ON u.email = o.email_usuario
                                     WHERE o.provedor = ? AND o.sujeito = ?');
        $stmt->execute([$id->provedor, $id->sujeito]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    private function contaPorEmail(string $email): ?array
    {
        $stmt = $this->pdo->prepare('SELECT email, email_verified, nomeDeUsuario FROM user WHERE email = ?');
        $stmt->execute([$email]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    private function semApelido(array $conta): bool
    {
        return trim((string) ($conta['nomeDeUsuario'] ?? '')) === '';
    }

    private static function senhaInutilizavel(): string
    {
        return password_hash(bin2hex(random_bytes(32)), PASSWORD_BCRYPT);
    }
}
