<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * table file.
 *
 * @package    local_kopere_dashboard
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_kopere_dashboard\html;

/**
 * Class table
 *
 * @package local_kopere_dashboard\html
 */
class table {
    /** @var string */
    public $tableid;

    /**
     * table constructor.
     *
     * @param string $adicional
     */
    public function __construct($adicional = "") {
        $this->tableid = "table_" . uniqid();
        echo "<table id='{$this->tableid}' class='table table-hover' width='100%' {$adicional} \>";
    }

    /** @var array */
    private $colunas = [];
    /** @var null */
    private $click = null;
    /** @var null */
    private $id = null;
    /** @var bool */
    private $isprint = false;

    /**
     * Function set_click
     *
     * @param $exec
     * @param $chave
     */
    public function set_click($exec, $chave) {
        $this->click = [];
        $this->click["exec"] = $exec;
        $this->click["chave"] = $chave;
    }

    /**
     * Function set_click_redirect
     *
     * @param $url
     * @param $chave
     */
    public function set_click_redirect($url, $chave) {
        $this->click = [];
        $this->click["chave"] = $chave;
        $this->click["exec"] = "document.location.href='{$url}'";
    }

    /**
     * Function set_click_open
     *
     * @param $url
     * @param $chave
     */
    public function set_click_open($url, $chave) {
        $this->click = [];
        $this->click["chave"] = $chave;
        $this->click["exec"] = "window.open( '{$url}' )";
    }

    /**
     * Function set_id
     *
     * @param $id
     */
    public function set_id($id) {
        $this->id = $id;
    }

    /**
     * Function get_click
     *
     * @param $linha
     *
     * @return mixed|string
     */
    protected function get_click($linha) {
        if ($this->click == null) {
            return "";
        }

        $chaves = $this->click["chave"];

        if (!is_array($chaves)) {
            $chaves = [$chaves];
        }

        $exec = $this->click["exec"];
        foreach ($chaves as $chave) {

            if (is_array($linha)) {
                $valor = $linha[$chave];
            } else {
                $valor = $linha->$chave;
            }

            $exec = str_replace("{{$chave}}", $valor, $exec);
        }

        return $exec;
    }

    /**
     * Function add_header
     *
     * @param $title
     * @param null $chave
     * @param null $funcao
     * @param null $styleheader
     * @param null $stylecol
     */
    public function add_header($title, $chave = null, $funcao = null, $styleheader = null, $stylecol = null) {
        $coluna = new table_header_item();
        $coluna->chave = $chave;
        $coluna->title = $title;
        $coluna->funcao = $funcao;
        $coluna->style_header = $styleheader;
        $coluna->style_col = $stylecol;

        $this->colunas[] = $coluna;
    }

    /**
     * Function print_header
     *
     * @param $header
     * @param string $class
     */
    public function print_header($header = null, $class = "") {
        if ($header == null) {
            $header = $this->colunas;
        }
        $this->colunas = [];
        echo "<thead>";
        echo "<tr class='{$class}'>";
        foreach ($header as $value) {
            echo "<th class='text-center' style='{$value->style_header}'>";
            if ($value->title == "") {
                echo "&nbsp;";
            } else {
                echo $value->title;
            }
            $this->colunas[] = $value;
            echo "</th>";
        }
        echo "</tr>";
        echo "</thead>";
        echo "\n";
        $this->isprint = true;
    }

    /**
     * Function set_row
     *
     * @param $linhas
     * @param string $class
     * @param bool $returnhtml
     * @return string|void
     */
    public function set_row($linhas, $class = "", $returnhtml = false) {
        $html = "";

        if (!$this->isprint && count($this->colunas)) {
            $this->print_header($this->colunas);
        }

        if ($this->click != null) {
            $html .= '<tbody class="hover-pointer">';
        } else {
            $html .= "<tbody>";
        }
        foreach ($linhas as $linha) {

            $textid = "";
            if ($this->id) {
                $chaveid = $this->id;
                if (is_array($linha)) {
                    $valorid = $linha[$chaveid];
                } else {
                    $valorid = $linha->$chaveid;
                }
                $textid = "id='{$valorid}'";
            }

            if ($this->click != null) {
                $html .= "<tr {$textid} onClick='{$this->get_click($linha)}'>";
            } else {
                $html .= "<tr>";
            }
            foreach ($this->colunas as $col) {
                $class = "{$class} {$col->style_col}";
                if ($col->funcao != null) {
                    $funcao = $col->funcao;
                    $html = $funcao($linha, $col->chave);

                    $this->print_row($html, $class);
                } else {
                    if (is_array($linha)) {
                        $this->print_row($linha[$col->chave], $class);
                    } else {
                        $chave = $col->chave;
                        $this->print_row($linha->$chave, $class);
                    }
                }

            }
            $html .= "</tr>";
        }
        $html .= "</tbody>";

        if ($returnhtml) {
            return $html;
        } else {
            echo $html;
        }
    }

    /**
     * Function print_row
     *
     * @param $html
     * @param string $class
     */
    public function print_row($html, $class = "") {
        echo "<td class='{$class}'>";
        echo $html;
        echo "</td>";
    }

    /**
     * Function close
     *
     * @param bool $datatable
     * @param null $extras
     */
    public function close($datatable = false, $extras = null, $returnhtml = false) {
        global $PAGE;

        $html = "</table>";
        if ($datatable) {

            $initparams = [
                "autoWidth" => false,
            ];
            if ($extras) {
                $initparams = array_merge($initparams, $extras);
            }

            $json = json_encode($initparams);
            if (isset($json[800])) {
                $json = htmlspecialchars($json, ENT_COMPAT);
                $html .= "\n<input type=\"hidden\" id='tableparams_{$this->tableid}' value='{$json}'/>\n";
                $PAGE->requires->js_call_amd("local_kopere_dashboard/dataTables_init", "init", [$this->tableid, null]);
            } else {
                $PAGE->requires->js_call_amd("local_kopere_dashboard/dataTables_init", "init", [$this->tableid, $initparams]);
            }
        }

        if ($returnhtml) {
            return $html;
        } else {
            echo $html;
        }
    }
}
