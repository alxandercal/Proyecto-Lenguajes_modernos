# Manual de uso

## Para donadores

1. Entra a la página y presiona Crear cuenta. Elige "Dono alimento", escribe el nombre de tu negocio y tu zona.
2. En Mi panel presiona Publicar donación. Escribe qué donas, la cantidad, la unidad, hasta cuándo se puede consumir y dónde se recoge. Debajo de la cantidad ves a cuántos kilos equivale.
3. Mientras nadie la reserve puedes editarla, cancelarla o borrarla desde Mi panel.
4. Cuando una organización la reserva, en Mi panel aparece el botón Confirmar entrega.
5. Al entregar, presiona Confirmar entrega. Escribe el nombre de quien recibió, una nota y, si quieres, el enlace a una foto guardada en Drive o Google Fotos.
6. En Mi panel ves los kilos que has rescatado y cuántas entregas llevas.

## Para organizaciones receptoras

1. Crea tu cuenta eligiendo "Recibo alimento" y tu zona. La zona sirve para calcular qué tan cerca está cada donación.
2. En Donaciones ves todo lo disponible ordenado por prioridad. Usa los filtros de texto, categoría, zona y vigencia.
3. Presiona "¿Por qué está en este lugar?" para ver los puntos de urgencia, cercanía y volumen.
4. Abre una donación y presiona Reservar. Si otra organización la reservó antes verás un aviso y no se aparta dos veces.
5. En Mis reservas ves lo que tienes por recoger. Si ya no puedes ir, presiona Liberar para que otra organización la aproveche.
6. Cuando el donador confirma la entrega, en Mis reservas aparecen los kilos recibidos.

## Para el administrador

1. Registra una cuenta como receptor.
2. En la consola de Firebase abre Firestore Database, colección `users`, el documento con tu uid, y cambia `role` a `ADMIN`.
3. Al entrar verás Indicadores con los kilos recuperados de toda la plataforma, donaciones por estado, kilos por categoría y por zona, y los donadores con más kilos.

## Mensajes frecuentes

| Mensaje | Qué significa |
| --- | --- |
| Otra organización ya reservó esta donación | Llegaste tarde, alguien la apartó primero |
| Solo puedes editar donaciones publicadas | Ya tiene reserva o está cerrada |
| Solo se borran donaciones que nunca se reservaron | Usa Cancelar |
| Tu sesión venció | Vuelve a iniciar sesión |
| No hay conexión con la API | La API está apagada o la dirección en `.env` está mal |
