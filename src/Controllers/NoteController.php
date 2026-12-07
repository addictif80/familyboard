<?php
namespace App\Controllers;

use App\Core\Session;
use App\Models\Note;
use App\Models\User;

class NoteController extends BaseController
{
    public function index(array $params): void
    {
        $this->requireAuth();
        $this->requireModule('notes');
        $user     = Session::user();
        $familyId = (int)$user['family_id'];

        // Raccourci PWA Android "Nouvelle note" (voir public/manifest.json, shortcuts) — ouvre
        // directement l'éditeur d'une note vierge plutôt que la liste.
        if (!empty($_GET['new'])) {
            $id = Note::create($familyId, (int)$user['id'], '', '');
            header('Location: ' . BASE_URL . '/notes/' . $id);
            exit;
        }

        $notes   = Note::getForUser($familyId, (int)$user['id']);
        $members = array_values(array_filter(
            User::getByFamily($familyId),
            fn($m) => (int)$m['id'] !== (int)$user['id']
        ));

        require BASE_PATH . '/templates/notes/index.php';
    }

    public function show(array $params): void
    {
        $this->requireAuth();
        $this->requireModule('notes');
        $user   = Session::user();
        $noteId = (int)$params['id'];

        if (!Note::hasAccess($noteId, (int)$user['id'])) {
            header('Location: ' . BASE_URL . '/notes');
            exit;
        }
        $note = Note::getById($noteId);
        if (!$note || (int)$note['family_id'] !== (int)$user['family_id']) {
            header('Location: ' . BASE_URL . '/notes');
            exit;
        }
        $members = array_values(array_filter(
            User::getByFamily((int)$user['family_id']),
            fn($m) => (int)$m['id'] !== (int)$user['id']
        ));

        require BASE_PATH . '/templates/notes/show.php';
    }

    public function create(array $params): void
    {
        $this->requireAuth();
        $this->json(function () {
            $user = Session::user();
            $id = Note::create((int)$user['family_id'], (int)$user['id'], '', '');
            return ['success' => true, 'id' => $id];
        });
    }

    public function update(array $params): void
    {
        $this->requireAuth();
        $this->json(function () use ($params) {
            $user   = Session::user();
            $noteId = (int)$params['id'];
            if (!Note::hasAccess($noteId, (int)$user['id'])) {
                return ['success' => false, 'error' => 'Non autorisé.'];
            }
            $d = $this->jsonInput();
            Note::update($noteId, trim((string)($d['title'] ?? '')), (string)($d['content'] ?? ''));
            return ['success' => true];
        });
    }

    public function togglePin(array $params): void
    {
        $this->requireAuth();
        $this->json(function () use ($params) {
            $user = Session::user();
            Note::togglePinned((int)$params['id'], (int)$user['id']);
            return ['success' => true];
        });
    }

    public function share(array $params): void
    {
        $this->requireAuth();
        $this->json(function () use ($params) {
            $user = Session::user();
            $d = $this->jsonInput();
            $ids = array_values(array_filter(array_map('intval', (array)($d['member_ids'] ?? []))));
            Note::setMembers((int)$params['id'], (int)$user['id'], $ids);
            return ['success' => true];
        });
    }

    public function delete(array $params): void
    {
        $this->requireAuth();
        $this->json(function () use ($params) {
            $user = Session::user();
            Note::delete((int)$params['id'], (int)$user['id']);
            return ['success' => true];
        });
    }
}
