-- La 2FA par application stocke le secret TOTP CHIFFRÉ (App\Core\Crypto : « v1: » + base64, 83 caractères pour un secret de
-- 32) ; la colonne créée par add_two_factor_auth.sql ne faisait que 64 caractères. En mode SQL strict l'activation échouait
-- (« Data too long for column 'totp_secret' ») ; sans mode strict le secret était tronqué et le compte devenait impossible à
-- déverrouiller. Même taille que admin_accounts.totp_secret. Rejouable sans effet.
ALTER TABLE users MODIFY COLUMN totp_secret VARCHAR(255) NULL DEFAULT NULL;
