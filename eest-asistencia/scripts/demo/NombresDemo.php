<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

/**
 * Nombres ficticios para el generador de datos demo.
 *
 * Son nombres y apellidos comunes en la Argentina. Se dejaron afuera los
 * nombres y apellidos del personal de la escuela y de las cuentas demo
 * que se conservan, y combinaciones que coinciden con personas conocidas.
 */
class NombresDemo {
    public const ALUMNAS = [
        'Martina', 'Catalina', 'Emilia', 'Isabella', 'Mía', 'Delfina', 'Camila', 'Agustina', 'Milagros',
        'Abril', 'Julieta', 'Florencia', 'Micaela', 'Rocío', 'Candela', 'Malena', 'Morena', 'Pilar',
        'Josefina', 'Victoria', 'Brisa', 'Zoe', 'Renata', 'Ailén', 'Luana', 'Juana', 'Bianca',
        'Guadalupe', 'Ludmila', 'Aldana', 'Jazmín', 'Sol', 'Lara', 'Ana Paula', 'Tamara', 'Belén',
    ];

    public const ALUMNOS = [
        'Mateo', 'Benjamín', 'Thiago', 'Santiago', 'Joaquín', 'Tomás', 'Valentino', 'Bautista',
        'Facundo', 'Agustín', 'Nicolás', 'Franco', 'Ignacio', 'Gonzalo', 'Bruno', 'Lisandro', 'Ezequiel',
        'Felipe', 'Máximo', 'Ian', 'Alejo', 'Gael', 'Enzo', 'Tobías', 'Matías', 'Emiliano', 'Kevin',
        'Axel', 'Valentín', 'Simón', 'Federico', 'Lautaro', 'Dylan', 'Leandro', 'Camilo', 'Ciro',
    ];

    public const MADRES = [
        'Verónica', 'Claudia', 'Silvia', 'Marcela', 'Alejandra', 'Lorena', 'Soledad', 'Vanesa',
        'Mariana', 'Paola', 'Gisela', 'Cecilia', 'Fernanda', 'Analía', 'Daniela', 'Mónica', 'Patricia',
        'Adriana', 'Liliana', 'Graciela', 'Viviana', 'Noelia', 'Luciana', 'Eliana', 'Melina', 'Sandra',
        'Roxana', 'Mercedes', 'Elizabeth', 'Inés',
    ];

    public const PADRES = [
        'Gustavo', 'Marcelo', 'Pablo', 'Sebastián', 'Fernando', 'Hernán', 'Damián', 'Alejandro',
        'Javier', 'Mariano', 'Leonardo', 'Cristian', 'Walter', 'Rubén', 'Daniel', 'Claudio', 'Ricardo',
        'Luis', 'Jorge', 'Gabriel', 'Germán', 'Darío', 'Esteban', 'Maximiliano', 'Rodrigo', 'Ariel',
        'Fabián', 'Omar', 'Raúl', 'Eduardo', 'Guillermo', 'Emanuel', 'Hugo', 'Néstor',
    ];

    public const APELLIDOS = [
        'González', 'Rodríguez', 'López', 'Martínez', 'Pérez', 'García', 'Sosa', 'Álvarez', 'Torres',
        'Ruiz', 'Flores', 'Benítez', 'Herrera', 'Aguirre', 'Giménez', 'Molina', 'Silva', 'Castro',
        'Rojas', 'Núñez', 'Luna', 'Juárez', 'Cabrera', 'Ríos', 'Ferreyra', 'Godoy', 'Domínguez',
        'Moreno', 'Peralta', 'Vega', 'Carrizo', 'Quiroga', 'Ojeda', 'Ponce', 'Vera', 'Cardozo',
        'Navarro', 'Coronel', 'Figueroa', 'Cáceres', 'Vázquez', 'Ramos', 'Paz', 'Arias', 'Maidana',
        'Bustos', 'Mendoza', 'Bravo', 'Ibáñez', 'Toledo', 'Barrios', 'Campos', 'Ayala', 'Zalazar',
        'Escobar', 'Lucero', 'Miranda', 'Insaurralde', 'Correa', 'Funes', 'Arce', 'Villar', 'Méndez',
        'Montenegro', 'Olmedo', 'Palacios', 'Robledo', 'Salinas', 'Sequeira', 'Valdez',
    ];

    /** Adultos autorizados a retirar (además del tutor). */
    public const PARENTESCOS = ['abuela', 'abuelo', 'tía', 'tío', 'hermana mayor', 'hermano mayor'];

    /**
     * Combinaciones de nombre y apellido que coinciden con personas
     * conocidas: no se usan aunque las listas las permitan.
     */
    private const CONOCIDOS = [
        'lautaro martinez', 'emiliano martinez', 'lisandro martinez', 'nicolas gonzalez', 'enzo perez',
        'leandro paredes', 'gonzalo higuain', 'ezequiel lavezzi', 'carlos tevez', 'valentin castellanos',
        'ivan marcone', 'franco armani', 'joaquin correa', 'angel correa', 'nicolas paz', 'facundo medina',
        'maximo perrone', 'thiago almada', 'federico redondo', 'gonzalo montiel', 'lucas martinez',
        'santiago garcia', 'mateo retegui', 'tomas palacios', 'valentino lopez', 'mia ruiz',
        'santiago sosa', 'ignacio fernandez', 'bruno zuculini', 'facundo campazzo', 'agustin rossi',
    ];

    /** Texto en minúsculas, sin tildes ni ñ, solo letras (para emails). */
    public static function paraEmail(string $texto): string {
        $t = mb_strtolower(trim($texto), 'UTF-8');
        $t = strtr($t, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);
        return preg_replace('/[^a-z]/', '', $t);
    }

    /** Email "nombre.apellido@dominio" (primer nombre y primer apellido). */
    public static function email(string $nombre, string $apellido, string $dominio, int $numero = 1): string {
        $n = self::paraEmail(explode(' ', $nombre)[0]);
        $a = self::paraEmail(str_replace(' ', '', $apellido));
        return $n . '.' . $a . ($numero > 1 ? $numero : '') . '@' . $dominio;
    }

    /** true si la combinación coincide con una persona conocida. */
    public static function esConocido(string $nombre, string $apellido): bool {
        $clave = self::paraEmail(explode(' ', $nombre)[0]) . ' ' . self::paraEmail($apellido);
        return in_array($clave, self::CONOCIDOS, true);
    }
}
