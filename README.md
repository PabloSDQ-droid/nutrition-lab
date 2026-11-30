# Nutrition Lab — USDA FoodData Central

**Autor:** Pablo Galarza  
**Asignatura:** Desarrollo de Software Moderno

Aplicación PHP basada en el código del ZIP proporcionado para el laboratorio. Consulta datos nutricionales de USDA FoodData Central, registra alimentos en MariaDB y calcula un menú de ejemplo ajustado a un objetivo energético estimado.

## Objetivo del laboratorio

Demostrar dos casos de uso de la API:

1. Consultar un alimento y comprobar que la integración funciona.
2. Consultar varios alimentos y utilizar sus nutrientes para calcular las porciones y el aporte de un menú diario.

FoodData Central aporta la composición de los alimentos. El cálculo del objetivo calórico, la selección del menú y el ajuste de las porciones se realizan en PHP.

## Tecnologías

- PHP 8.4 con Apache, cURL y MySQLi.
- MariaDB 11.4.
- Docker y Docker Compose.
- API REST de USDA FoodData Central.

## Requisitos

- Docker Desktop iniciado y Docker Compose disponible.
- Una API key de FoodData Central, solicitada en https://fdc.nal.usda.gov/api-key-signup/.
- Conexión a internet para descargar las imágenes y consultar la API. La página también utiliza recursos de estilo externos.

## Ejecución

1. Descargar o clonar el repositorio y abrir una terminal en la carpeta que contiene `compose.yaml`.
2. Crear `.env` copiando `.env.example`:

   ```bash
   cp .env.example .env
   ```

3. Editar `.env` y colocar la clave personal:

   ```dotenv
   USDA_API_KEY=TU_CLAVE
   ```

4. Construir e iniciar los servicios:

   ```bash
   docker compose up -d --build
   ```

5. Comprobar su estado:

   ```bash
   docker compose ps
   ```

6. Abrir las páginas:

   - Consulta individual: http://localhost:8085/
   - Menú personalizado: http://localhost:8085/menu.php

MariaDB crea la base `nutrition` e importa `data.sql` al inicializar un volumen nuevo. Los datos se conservan en el volumen `db_data`. La aplicación espera a que la comprobación de salud de la base de datos sea satisfactoria.

Para aplicar cambios a los archivos PHP, ejecutar nuevamente `docker compose up -d --build`, ya que el código se copia a la imagen.

Para detener los servicios conservando los datos:

```bash
docker compose down
```

`.env` está excluido de Git y del contexto de construcción de Docker. La imagen copia únicamente los archivos PHP y `style.css`. Las contraseñas de MariaDB incluidas en `compose.yaml` son las de este entorno local de laboratorio.

## Prueba 1: consulta individual

**Endpoint:** `GET https://api.nal.usda.gov/fdc/v1/foods/search`

Se verificó primero una búsqueda directa con `query=apple` y `pageSize=1`. La respuesta incluyó `fdcId: 454004` y `description: APPLE`.

Después se realizó la consulta desde la aplicación:

| Campo | Valor utilizado |
| --- | --- |
| Alimento | `apple` |
| Cantidad | `1` |
| Medida del formulario | `Piece(s) 50 G` |
| Peso calculado | 50 g |
| Energía obtenida para la porción | 26 kcal |
| Registro en la base de datos | `Record inserted successfully` |

La consulta individual utiliza el primer resultado de búsqueda. Las medidas del formulario representan los pesos fijos indicados en sus opciones.

## Prueba 2: menú personalizado

**Endpoint:** `GET https://api.nal.usda.gov/fdc/v1/foods`

Una petición obtiene 11 alimentos mediante sus identificadores FDC, con formato `abridged` y los nutrientes `203` (proteína), `204` (grasa), `205` (carbohidratos) y `208` (energía en kcal).

El perfil de ejemplo se define en las variables iniciales de `menu.php`:

| Dato | Valor |
| --- | --- |
| Peso | 64 kg |
| Edad | 21 años |
| Estatura | 170 cm |
| Sexo utilizado en la fórmula | Masculino |
| Objetivo | Aumentar masa muscular |
| Factor de actividad asumido para el LAB | 1,55 |
| Superávit del ejemplo | 300 kcal/día |

Se emplea Mifflin–St Jeor para estimar el gasto en reposo:

```text
Reposo = 10 × peso(kg) + 6,25 × altura(cm) − 5 × edad(años) + 5
Reposo = 1.602,5 kcal/día
Mantenimiento estimado = 1.602,5 × 1,55 = 2.483,875 kcal/día
Objetivo antes de redondear = 2.483,875 + 300 = 2.783,875 kcal/día
Objetivo redondeado a centenas = 2.800 kcal/día
```

La aplicación calcula la energía del menú base con los datos de USDA. Luego multiplica sus porciones por `objetivo / calorías del menú base`, redondea los gramos y recalcula los nutrientes. Para cada porción:

```text
Nutriente de la porción = valor por 100 g × gramos de la porción / 100
```

**Resultado observado:** respuesta HTTP 200, 11 alimentos recibidos y 14 porciones distribuidas entre desayuno, almuerzo, merienda y cena.

| Resultado diario mostrado | Valor |
| --- | ---: |
| Energía | 2.794,4 kcal |
| Proteína | 138,7 g |
| Carbohidratos | 368,0 g |
| Grasa | 87,2 g |
| Diferencia frente a la meta | −5,7 kcal |

La diferencia proviene del redondeo de las porciones a gramos enteros. Los totales se suman antes de redondear sus valores para mostrarlos en pantalla. Los resultados documentan la ejecución del laboratorio y pueden variar si cambia la información de la API.

El factor de actividad es un supuesto del ejemplo, no una medición. El menú es una demostración académica: se ajusta por calorías y no optimiza metas de otros nutrientes. Los pesos corresponden al estado indicado de cada alimento: seco, crudo o cocido.

## Evidencias

### 01 — Consulta directa a la API

Se muestran el criterio `apple` y el alimento devuelto por USDA.

![Consulta directa de apple](evidencias/01-consulta-apple.png)

### 02 — Consulta desde PHP y registro en MariaDB

Se muestran los nutrientes de la porción y la confirmación de inserción.

![Consulta individual desde la aplicación](evidencias/02-consulta-aplicacion.png)

### 03 — Menú personalizado completo

Se muestran el perfil, el objetivo estimado, el estado HTTP 200, las porciones, los nutrientes y el total diario.

![Menú personalizado y totales](evidencias/03-menu-personalizado.png)

## Cambios respecto al ZIP original

- Configuración reproducible mediante Dockerfile y Docker Compose.
- Conexión a la base de datos y acceso a la API key mediante variables de entorno.
- Clave primaria autoincremental en `food_plan`.
- Corrección del orden y los tipos de parámetros al guardar cantidad y medida.
- Ajuste de los nutrientes según el peso de la porción.
- Página `menu.php` con consulta de varios alimentos, validación de respuesta y unidades, cálculo de porciones y totales.
- Documentación y capturas de las pruebas.

## Referencias

- [USDA FoodData Central — API Guide](https://fdc.nal.usda.gov/api-guide/).
- [Mifflin et al. (1990) — A new predictive equation for resting energy expenditure in healthy individuals](https://pubmed.ncbi.nlm.nih.gov/2305711/).
- [HPRC — Trying to gain muscle? Use these fueling strategies to bulk up](https://www.hprc-online.org/physical-fitness/training-performance/trying-gain-muscle-use-these-fueling-strategies-bulk).
