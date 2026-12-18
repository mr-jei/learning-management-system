<?php

class Assignment {
    private string $assignmentId;
    private string $title;
    private string $dueDate;

    private string $instructions;
    private ?string $fileName;
    private ?string $storedName;

    public function __construct(string $assignmentId, string $title, string $dueDate, string $instructions = '',
                                ?string $fileName = null, ?string $storedName = null) {
        $this->instructions = $instructions;
        $this->fileName = $fileName;
        $this->storedName = $storedName;
        $this->assignmentId = $assignmentId;
        $this->title = $title;
        $this->dueDate = $dueDate;
    }

    public function getAssignmentId(): string { return $this->assignmentId; }
    public function getTitle(): string { return $this->title; }
    public function getDueDate(): string { return $this->dueDate; }
    public function getInstructions(): string { return $this->instructions; }
    public function getFileName(): ?string { return $this->fileName; }
    public function getStoredName(): ?string { return $this->storedName; }
}