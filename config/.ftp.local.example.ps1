# ============================================================================
# Plantilla de credenciales FTP/SFTP para el servidor de trabajo.
# Copiar este archivo como:  config/.ftp.local.ps1
# y completar los valores reales.  config/.ftp.local.ps1 está en .gitignore
# y NUNCA debe commitearse.
# ============================================================================

@{
    # FTP o SFTP. Con SFTP se ignora 'protocol' y se usa sftp://
    protocol   = 'ftp'          # 'ftp' | 'ftps' | 'sftp'
    host       = 'ftp.ejemplo.cl'
    port       = 21             # 21 FTP/FTPS, 22 SFTP
    user       = 'usuario'
    pass       = 'contraseña'

    # Carpeta remota raíz del sistema (sin barra final).
    # Ejemplo: '/public_html/rem'  o  '/var/www/rem'
    remotePath = '/public_html/rem'

    # true = modo pasivo (recomendado detrás de firewalls/NAT)
    passive    = $true

    # Certificado TLS: true sólo si el servidor tiene certificado válido.
    # Para FTP con certificado autofirmado poner $false.
    verifySsl  = $true
}
