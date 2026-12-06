<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Chaînes françaises.
 *
 * @package    local_governtraining
 * @copyright  2026 Martin Simard
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['alreadyimported'] = 'Cette formation est déjà dans Moodle ({$a}). Cochez « Remplacer » pour la reconstruire; l\'achèvement de chacun est alors remis à zéro.';
$string['categoryname'] = 'Catégorie de cours';
$string['categoryname_desc'] = 'Nom de la catégorie où vont les formations importées (créée à la première importation).';
$string['governtraining:import'] = 'Importer des formations GOVERN²';
$string['governurl'] = 'URL des notifications GOVERN²';
$string['governurl_desc'] = 'L\'URL de votre instance GOVERN² (par exemple, https://govern.example.com). Si définie, cliquer sur l\'icône de notification dans Moodle ouvrira les notifications GOVERN² à la place. Laissez vide pour utiliser les notifications intégrées de Moodle.';
$string['groupbasedn'] = 'DN de base des groupes de l\'annuaire';
$string['groupbasedn_desc'] = 'Où sont cherchés (sous-arbre) les groupes nommés par une formation, par exemple ou=Groups,dc=example,dc=org. Lus par la connexion de l\'authentification LDAP. Vide : les groupes d\'accès ne sont pas remplis.';
$string['imported'] = 'Formation importée : {$a}';
$string['importpage'] = 'Importer un paquet de formation';
$string['importpage_help'] = 'Téléversez un paquet de cours produit dans GOVERN² (Formation → Construire → Cours Moodle). Chaque page doit être consultée et le questionnaire réussi; le cours est achevé lorsque tout l\'est.';
$string['invalidpackage'] = 'Paquet de formation non valide : {$a}';
$string['minpassmark'] = 'Note de passage minimale (%)';
$string['minpassmark_desc'] = 'Un paquet qui demande une note de passage plus basse reçoit celle-ci.';
$string['needsmarking'] = 'Ce test contient une question qu\'une personne doit corriger (mod/quiz:grade).';
$string['nomarker'] = 'Personne dans ce cours ne peut encore la corriger.';
$string['package'] = 'Paquet de cours (.moodle-course.zip)';
$string['pluginname'] = 'Formation GOVERN²';
$string['privacy:metadata'] = 'L\'importateur de formations GOVERN² ne conserve aucune donnée personnelle; les cours qu\'il crée utilisent le suivi d\'achèvement de Moodle.';
$string['replace'] = 'Remplacer si déjà importée (remet l\'achèvement à zéro)';
$string['settings'] = 'Paramètres';
$string['tasksync'] = 'Copier de l\'annuaire les publics des cours govern';

// Profile page - LDAP attributes
$string['directoryinfo'] = 'Informations de l\'annuaire';
$string['rank'] = 'Grade';
$string['unit'] = 'Unité';
$string['jobtitle'] = 'Poste';
$string['phone'] = 'Téléphone';
$string['mobile'] = 'Mobile';
$string['employeenumber'] = 'Matricule';
