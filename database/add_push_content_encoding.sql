-- Format de chiffrement Web Push de chaque abonnement. Jusqu'ici le serveur envoyait toujours en « aesgcm » (ancien brouillon),
-- le défaut de la bibliothèque, alors que le standard (RFC 8291) est « aes128gcm » : le seul accepté par Safari / iOS et
-- Firefox récents. Le navigateur annonce ceux qu'il supporte (PushManager.supportedContentEncodings) ; NULL = abonnement
-- ancien, envoyé en aes128gcm (tous les navigateurs actuels le supportent).
ALTER TABLE push_subscriptions ADD COLUMN IF NOT EXISTS content_encoding VARCHAR(16) NULL DEFAULT NULL;
